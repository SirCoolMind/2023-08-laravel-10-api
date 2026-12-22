<?php

namespace Tests\Feature\Vehicles;

use App\Models\User;
use HafizRuslan\Vehicles\Models\Vehicle;
use HafizRuslan\Vehicles\Models\VehiclePart;
use HafizRuslan\Vehicles\Models\VehiclePartChange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;
use Tests\TestCase;

class VehiclesApiTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/vehicles/v1/admin';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        Passport::actingAs($this->user);
    }

    private function lc135(array $attributes = []): array
    {
        return $this->postJson(self::API.'/vehicles', [
            'name'            => 'My LC135',
            'make'            => 'Yamaha',
            'model'           => 'LC135 v2',
            'year'            => 2016,
            'plate_no'        => 'VDJ 1335',
            'current_mileage' => 10000,
            'model_key'       => 'lc135-v2',
            ...$attributes,
        ])->assertCreated()->json('data');
    }

    private function part(array $vehicle, string $slot): array
    {
        return collect($vehicle['parts'])->firstWhere('slot_key', $slot);
    }

    private function log(int $partId, array $fields = [])
    {
        return $this->postJson(self::API."/parts/{$partId}/changes", [
            'changed_at' => now()->toDateString(),
            'mileage'    => 10000,
            ...$fields,
        ]);
    }

    private function partState(int $vehicleId, string $slot): array
    {
        $vehicle = $this->getJson(self::API."/vehicles/{$vehicleId}")->assertOk()->json('data');

        return $this->part($vehicle, $slot);
    }

    public function test_creating_an_lc135_vehicle_seeds_the_default_parts()
    {
        $vehicle = $this->lc135();

        $this->assertCount(17, $vehicle['parts']);
        $oil = $this->part($vehicle, 'engine_oil');
        $this->assertSame('Engine oil', $oil['name']);
        $this->assertSame('Engine', $oil['category']);
        $this->assertSame(3000, $oil['interval_km']);
        $this->assertSame(3, $oil['interval_months']);
        $this->assertSame('never', $oil['status']);
        $this->assertSame(0, $oil['changes_count']);
        $this->assertNull($oil['last_change']);
        $this->assertNull($this->part($vehicle, 'headlight')['interval_km']);
        $this->assertSame(24, $this->part($vehicle, 'battery')['interval_months']);

        $plain = $this->postJson(self::API.'/vehicles', ['name' => 'Car'])->assertCreated()->json('data');
        $this->assertSame([], $plain['parts']);
        $this->assertSame(0, $plain['current_mileage']);

        $this->postJson(self::API.'/vehicles', ['name' => 'X', 'model_key' => 'other'])->assertUnprocessable();
        $this->postJson(self::API.'/vehicles', [])->assertUnprocessable();
    }

    public function test_vehicle_crud_and_list_counts()
    {
        $vehicle = $this->lc135();
        $id = $vehicle['id'];

        $this->putJson(self::API."/vehicles/{$id}", ['name' => 'Renamed', 'plate_no' => 'ABC 1', 'model_key' => 'lc135-v2'])
            ->assertOk()->assertJsonPath('data.name', 'Renamed')->assertJsonPath('data.plate_no', 'ABC 1');

        $oilId = $this->part($vehicle, 'engine_oil')['id'];
        $this->log($oilId, ['mileage' => 1000])->assertCreated();

        $this->patchJson(self::API."/vehicles/{$id}/mileage", ['current_mileage' => 20000])
            ->assertOk()->assertJsonPath('data.current_mileage', 20000);
        $this->patchJson(self::API."/vehicles/{$id}/mileage", [])->assertUnprocessable();

        $list = $this->getJson(self::API.'/vehicles')->assertOk()->json('data');
        $this->assertCount(1, $list);
        $this->assertSame(17, $list[0]['parts_count']);
        $this->assertSame(1, $list[0]['overdue_count']);
        $this->assertSame(0, $list[0]['soon_count']);

        $this->deleteJson(self::API."/vehicles/{$id}")->assertOk();
        $this->assertDatabaseCount('vehicles', 0);
        $this->assertDatabaseCount('vehicle_parts', 0);
        $this->assertDatabaseCount('vehicle_part_changes', 0);
    }

    public function test_part_crud()
    {
        $vehicle = $this->lc135(['model_key' => null]);
        $id = $vehicle['id'];

        $part = $this->postJson(self::API."/vehicles/{$id}/parts", [
            'name' => 'Horn', 'category' => 'Electrical', 'interval_km' => 5000,
        ])->assertCreated()->assertJsonPath('data.status', 'never')->json('data');

        $this->putJson(self::API."/parts/{$part['id']}", ['name' => 'Loud horn', 'interval_months' => 6])
            ->assertOk()->assertJsonPath('data.name', 'Loud horn')->assertJsonPath('data.interval_months', 6);
        $this->postJson(self::API."/vehicles/{$id}/parts", [])->assertUnprocessable();

        $this->deleteJson(self::API."/parts/{$part['id']}")->assertOk();
        $this->assertDatabaseMissing('vehicle_parts', ['id' => $part['id']]);
    }

    public function test_change_crud_and_history_order()
    {
        $vehicle = $this->lc135();
        $oilId = $this->part($vehicle, 'engine_oil')['id'];

        $old = $this->log($oilId, ['changed_at' => '2026-01-10', 'mileage' => 5000, 'brand' => 'Shell'])
            ->assertCreated()->json('data');
        $new = $this->log($oilId, [
            'changed_at' => '2026-06-10', 'mileage' => 8000, 'brand' => 'Motul', 'part_number' => '3100',
            'store'      => 'Kedai Ah Seng', 'cost' => 38.5, 'notes' => 'Synthetic',
        ])->assertCreated()->assertJsonPath('data.cost', 38.5)->assertJsonPath('data.attachments', [])->json('data');

        $history = $this->getJson(self::API."/parts/{$oilId}/changes")->assertOk()->json('data');
        $this->assertSame([$new['id'], $old['id']], array_column($history, 'id'));
        $this->assertSame('2026-06-10', $history[0]['changed_at']);

        $this->putJson(self::API."/changes/{$new['id']}", ['changed_at' => '2026-06-11', 'mileage' => 8100, 'brand' => 'Castrol'])
            ->assertOk()->assertJsonPath('data.brand', 'Castrol')->assertJsonPath('data.mileage', 8100);
        $this->log($oilId, ['changed_at' => '', 'mileage' => ''])->assertUnprocessable();

        $this->deleteJson(self::API."/changes/{$old['id']}")->assertOk();
        $this->assertDatabaseCount('vehicle_part_changes', 1);
    }

    public function test_status_transitions()
    {
        $this->travelTo('2026-12-19 10:00:00');
        $vehicle = $this->lc135(['current_mileage' => 20000]);
        $id = $vehicle['id'];
        $chain = $this->part($vehicle, 'drive_chain')['id']; // 15,000 km only
        $oil = $this->part($vehicle, 'engine_oil')['id'];    // 3,000 km / 3 months

        $this->assertSame('never', $this->partState($id, 'drive_chain')['status']);

        $this->log($chain, ['changed_at' => '2026-12-01', 'mileage' => 19000])->assertCreated();
        $s = $this->partState($id, 'drive_chain');
        $this->assertSame(['ok', 34000, 14000, null, null], [$s['status'], $s['next_due_km'], $s['km_left'], $s['next_due_date'], $s['days_left']]);
        $this->assertSame(19000, $s['last_change']['mileage']);
        $this->assertSame(1, $s['changes_count']);

        // 1,500 km (10%) or less left is "soon"
        $this->patchJson(self::API."/vehicles/{$id}/mileage", ['current_mileage' => 32500])->assertOk();
        $s = $this->partState($id, 'drive_chain');
        $this->assertSame(['soon', 1500], [$s['status'], $s['km_left']]);

        $this->patchJson(self::API."/vehicles/{$id}/mileage", ['current_mileage' => 34001])->assertOk();
        $s = $this->partState($id, 'drive_chain');
        $this->assertSame(['overdue', -1], [$s['status'], $s['km_left']]);

        // Dates: oil changed on 2026-12-01 is due 2027-03-01, with plenty of km left
        $this->patchJson(self::API."/vehicles/{$id}/mileage", ['current_mileage' => 20000])->assertOk();
        $this->log($oil, ['changed_at' => '2026-12-01', 'mileage' => 19900])->assertCreated();
        $s = $this->partState($id, 'engine_oil');
        $this->assertSame(['ok', '2027-03-01', 72, 22900], [$s['status'], $s['next_due_date'], $s['days_left'], $s['next_due_km']]);

        $this->travelTo('2027-02-20 10:00:00');
        $s = $this->partState($id, 'engine_oil');
        $this->assertSame(['soon', 9], [$s['status'], $s['days_left']]);

        $this->travelTo('2027-03-02 10:00:00');
        $s = $this->partState($id, 'engine_oil');
        $this->assertSame(['overdue', -1], [$s['status'], $s['days_left']]);

        // No interval: ok once logged
        $lamp = $this->part($vehicle, 'headlight')['id'];
        $this->assertSame('never', $this->partState($id, 'headlight')['status']);
        $this->log($lamp, ['changed_at' => '2020-01-01', 'mileage' => 100])->assertCreated();
        $s = $this->partState($id, 'headlight');
        $this->assertSame(['ok', null, null], [$s['status'], $s['next_due_km'], $s['next_due_date']]);
    }

    public function test_logging_a_higher_mileage_raises_the_vehicle_mileage()
    {
        $vehicle = $this->lc135(['current_mileage' => 10000]);
        $id = $vehicle['id'];
        $oil = $this->part($vehicle, 'engine_oil')['id'];

        $this->log($oil, ['mileage' => 12000])->assertCreated();
        $this->assertSame(12000, Vehicle::find($id)->current_mileage);

        $this->log($oil, ['mileage' => 9000])->assertCreated();
        $this->assertSame(12000, Vehicle::find($id)->current_mileage);

        $change = $this->log($oil, ['mileage' => 11000])->json('data');
        $this->putJson(self::API."/changes/{$change['id']}", ['changed_at' => now()->toDateString(), 'mileage' => 13000])->assertOk();
        $this->assertSame(13000, Vehicle::find($id)->current_mileage);
    }

    public function test_suggestions_return_distinct_recent_brands_and_stores()
    {
        $vehicle = $this->lc135();
        $id = $vehicle['id'];
        $oil = $this->part($vehicle, 'engine_oil')['id'];
        $chain = $this->part($vehicle, 'drive_chain')['id'];

        $this->log($oil, ['changed_at' => '2026-01-01', 'brand' => 'Shell', 'store' => 'Ah Seng'])->assertCreated();
        $this->log($chain, ['changed_at' => '2026-03-01', 'brand' => 'DID', 'store' => 'Ah Seng'])->assertCreated();
        $this->log($oil, ['changed_at' => '2026-05-01', 'brand' => 'Motul', 'store' => 'Kedai Baru'])->assertCreated();
        $this->log($oil, ['changed_at' => '2026-06-01', 'brand' => ''])->assertCreated();

        $this->getJson(self::API."/vehicles/{$id}/suggestions")->assertOk()->assertExactJson([
            'brands' => ['Motul', 'DID', 'Shell'],
            'stores' => ['Kedai Baru', 'Ah Seng'],
        ]);
    }

    public function test_receipts_can_be_uploaded_added_and_removed_with_the_change()
    {
        Storage::fake('public');
        $vehicle = $this->lc135();
        $oil = $this->part($vehicle, 'engine_oil')['id'];

        $change = $this->post(self::API."/parts/{$oil}/changes", [
            'changed_at' => '2026-12-01',
            'mileage'    => 10500,
            'receipts'   => [UploadedFile::fake()->image('receipt1.jpg', 600, 400), UploadedFile::fake()->image('receipt2.png', 300, 300)],
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonCount(2, 'data.attachments')->json('data');

        $this->assertSame('receipt1.jpg', $change['attachments'][0]['filename']);
        $this->assertNotEmpty($change['attachments'][0]['source']);
        $this->assertDatabaseCount('uploaded_files', 2);
        $paths = \HafizRuslan\UploadedFiles\Models\UploadedFile::pluck('path');
        $paths->each(fn ($path) => Storage::disk('public')->assertExists($path));

        $this->post(self::API."/changes/{$change['id']}", [
            '_method'    => 'PUT',
            'changed_at' => '2026-12-01',
            'mileage'    => 10500,
            'receipts'   => [UploadedFile::fake()->image('receipt3.jpg')],
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonCount(3, 'data.attachments');

        $this->getJson(self::API."/parts/{$oil}/changes")->assertJsonCount(3, 'data.0.attachments');

        $this->post(self::API."/parts/{$oil}/changes", [
            'changed_at' => '2026-12-01', 'mileage' => 1, 'receipts' => [UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')],
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        $this->deleteJson(self::API."/changes/{$change['id']}")->assertOk();
        $paths->each(fn ($path) => Storage::disk('public')->assertMissing($path));
    }

    public function test_other_users_records_return_404()
    {
        $vehicle = $this->lc135();
        $id = $vehicle['id'];
        $oil = $this->part($vehicle, 'engine_oil')['id'];
        $change = $this->log($oil)->json('data');

        Passport::actingAs(User::factory()->create());

        $this->getJson(self::API.'/vehicles')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::API."/vehicles/{$id}")->assertNotFound();
        $this->putJson(self::API."/vehicles/{$id}", ['name' => 'Hijack'])->assertNotFound();
        $this->deleteJson(self::API."/vehicles/{$id}")->assertNotFound();
        $this->patchJson(self::API."/vehicles/{$id}/mileage", ['current_mileage' => 1])->assertNotFound();
        $this->getJson(self::API."/vehicles/{$id}/suggestions")->assertNotFound();
        $this->postJson(self::API."/vehicles/{$id}/parts", ['name' => 'Spy'])->assertNotFound();
        $this->putJson(self::API."/parts/{$oil}", ['name' => 'Hijack'])->assertNotFound();
        $this->deleteJson(self::API."/parts/{$oil}")->assertNotFound();
        $this->getJson(self::API."/parts/{$oil}/changes")->assertNotFound();
        $this->log($oil)->assertNotFound();
        $this->putJson(self::API."/changes/{$change['id']}", ['changed_at' => '2026-01-01', 'mileage' => 1])->assertNotFound();
        $this->deleteJson(self::API."/changes/{$change['id']}")->assertNotFound();

        $this->assertSame(1, Vehicle::count());
        $this->assertSame(17, VehiclePart::count());
        $this->assertSame(1, VehiclePartChange::count());
        $this->assertSame('My LC135', Vehicle::find($id)->name);
    }

    public function test_requires_authentication()
    {
        $this->app['auth']->forgetGuards();
        $this->refreshApplication();

        $this->getJson(self::API.'/vehicles')->assertUnauthorized();
    }
}
