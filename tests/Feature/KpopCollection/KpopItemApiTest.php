<?php

namespace Tests\Feature\KpopCollection;

use App\Models\User;
use HafizRuslan\KpopCollection\app\Models\KpopEra;
use HafizRuslan\KpopCollection\app\Models\KpopItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class KpopItemApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        Passport::actingAs($this->user);
    }

    public function test_it_creates_an_era_with_versions()
    {
        $this->postJson('/api/kpop/v1/admin/kpop-era', [
            'name'     => 'Armageddon',
            'versions' => [['name' => 'Superior'], ['name' => 'Zine']],
        ])->assertOk()->assertJsonCount(2, 'data.versions');

        $this->postJson('/api/kpop/v1/admin/kpop-era', ['name' => 'Armageddon'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    }

    public function test_it_stores_the_bought_price_in_cents()
    {
        [$era, $version] = $this->era();

        $response = $this->postJson('/api/kpop/v1/admin/kpop-item', [
            'artist_name'         => 'Karina',
            'kpop_era_id'         => ['id' => $era->id],
            'kpop_era_version_id' => ['id' => $version->id],
            'bought_price'        => '12.50',
            'bought_place'        => 'Shopee',
        ])->assertOk();

        $response->assertJsonPath('data.bought_price', '12.50')
            ->assertJsonPath('data.kpop_era_id.name', 'Armageddon')
            ->assertJsonPath('data.kpop_era_version_id.name', 'Superior');

        $this->assertDatabaseHas('kpop_items', ['artist_name' => 'Karina', 'bought_price' => 1250, 'user_id' => $this->user->id]);
    }

    public function test_the_version_must_belong_to_the_era()
    {
        [$era] = $this->era();
        [, $otherVersion] = $this->era('Whiplash');

        $this->postJson('/api/kpop/v1/admin/kpop-item', [
            'artist_name'         => 'Winter',
            'kpop_era_id'         => ['id' => $era->id],
            'kpop_era_version_id' => ['id' => $otherVersion->id],
        ])->assertStatus(422)->assertJsonValidationErrors(['kpop_era_version_id']);
    }

    public function test_photocards_are_private_and_searchable()
    {
        [$era, $version] = $this->era();
        $theirs = $this->item(User::factory()->create(), $era, $version, 'Ningning');
        $this->item($this->user, $era, $version, 'Giselle');
        $this->item($this->user, $era, $version, 'Karina');

        $this->getJson('/api/kpop/v1/admin/kpop-item')->assertJsonCount(2, 'data');
        $this->getJson('/api/kpop/v1/admin/kpop-item?q=kari')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.artist_name', 'Karina');
        $this->getJson('/api/kpop/v1/admin/kpop-item?q=armag')->assertJsonCount(2, 'data');
        $this->getJson('/api/kpop/v1/admin/kpop-item?sort_by=artist_name&order_by=desc')
            ->assertJsonPath('data.0.artist_name', 'Karina');

        $this->getJson("/api/kpop/v1/admin/kpop-item/{$theirs->id}")->assertNotFound();
        $this->deleteJson("/api/kpop/v1/admin/kpop-item/{$theirs->id}")->assertNotFound();
    }

    public function test_an_era_in_use_cannot_be_deleted()
    {
        [$era, $version] = $this->era();
        $this->item($this->user, $era, $version, 'Karina');

        $this->deleteJson("/api/kpop/v1/admin/kpop-era/{$era->id}")->assertStatus(422);
        $this->assertDatabaseHas('kpop_eras', ['id' => $era->id]);
    }

    public function test_the_summary_counts_only_my_photocards()
    {
        [$era, $version] = $this->era();
        $this->item(User::factory()->create(), $era, $version, 'Ningning');
        $this->item($this->user, $era, $version, 'Karina')->forceFill(['bought_price' => 1250])->save();
        $this->item($this->user, $era, $version, 'Karina')->forceFill(['bought_price' => 750])->save();
        $this->item($this->user, $era, $version, 'Winter');

        $this->getJson('/api/kpop/v1/admin/kpop-summary')
            ->assertOk()
            ->assertJsonPath('data.total_items', 3)
            ->assertJsonPath('data.total_spent', '20.00')
            ->assertJsonPath('data.average_price', '10.00')
            ->assertJsonPath('data.artists_count', 2)
            ->assertJsonPath('data.by_artist.0', ['name' => 'Karina', 'total' => 2])
            ->assertJsonPath('data.by_era.0.total', 3)
            ->assertJsonCount(3, 'data.latest');

        $this->getJson('/api/kpop/v1/admin/kpop-era')->assertJsonPath('data.0.items_count', 3);
    }

    private function era(string $name = 'Armageddon'): array
    {
        $id = $this->postJson('/api/kpop/v1/admin/kpop-era', [
            'name'     => $name,
            'versions' => [['name' => 'Superior']],
        ])->json('data.id');

        $era = KpopEra::with('versions')->find($id);

        return [$era, $era->versions->first()];
    }

    private function item(User $owner, $era, $version, string $artist): KpopItem
    {
        $item = new KpopItem();
        $item->artist_name = $artist;
        $item->kpop_era_id = $era->id;
        $item->kpop_era_version_id = $version->id;
        $item->user_id = $owner->id;
        $item->project_id = KpopItem::DEFAULT_PROJECT_ID;
        $item->save();

        return $item;
    }
}
