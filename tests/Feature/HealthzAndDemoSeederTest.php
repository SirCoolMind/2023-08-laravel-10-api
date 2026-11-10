<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use HafizRuslan\Finance\Models\MoneyCategory;
use HafizRuslan\WorkProject\Models\MeetingNote;
use HafizRuslan\WorkProject\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;
use RuntimeException;
use Tests\TestCase;

/**
 * GET /api/healthz for the login page, and the local-only DemoSeeder behind its persona cards.
 */
class HealthzAndDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    // breakDatabase() switches the default connection; the test transaction stays on the real one.
    protected array $connectionsToTransact = ['sqlite'];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake(MeetingNote::DISK);
    }

    public function test_outside_local_healthz_only_says_ok()
    {
        $this->getJson('/api/healthz')->assertOk()->assertExactJson(['status' => 'ok']);
    }

    public function test_outside_local_a_broken_database_is_a_bare_503()
    {
        $this->breakDatabase();

        $this->getJson('/api/healthz')->assertStatus(503)->assertExactJson(['status' => 'down']);
    }

    public function test_on_local_a_broken_database_is_not_connected()
    {
        $this->asLocal();
        $this->breakDatabase();

        $this->getJson('/api/healthz')
            ->assertStatus(503)
            ->assertExactJson(['status' => 'down', 'env' => 'local', 'database' => 'not_connected', 'personas' => []]);
    }

    public function test_on_local_the_database_is_not_ready_until_migrated_and_seeded()
    {
        $this->asLocal();

        $this->getJson('/api/healthz')
            ->assertOk()
            ->assertExactJson(['status' => 'ok', 'env' => 'local', 'database' => 'not_ready', 'personas' => []]);

        $this->seed(DemoSeeder::class);
        $this->getJson('/api/healthz')->assertJsonPath('database', 'ready');

        // A pending migration makes it not ready again.
        DB::table('migrations')->orderByDesc('id')->limit(1)->delete();
        $this->getJson('/api/healthz')->assertJsonPath('database', 'not_ready')->assertJsonPath('personas', []);
    }

    public function test_every_persona_can_sign_in_with_the_listed_password()
    {
        $this->asLocal();
        $this->seed(DemoSeeder::class);
        $this->configurePasswordClient();

        $personas = $this->getJson('/api/healthz')->assertJsonPath('database', 'ready')->json('personas');

        $this->assertSame(['Owner', 'Admin', 'Manager', 'Staff', 'Fresh user'], array_column($personas, 'role'));

        foreach ($personas as $persona) {
            $this->postJson('/api/login', ['email' => $persona['email'], 'password' => $persona['password']])
                ->assertOk()
                ->assertJsonPath('data.user_data.email', $persona['email']);
        }

        // The fresh user really starts empty.
        $fresh = User::where('email', 'new@example.com')->firstOrFail();
        $this->assertSame(0, MoneyCategory::where('user_id', $fresh->id)->count());
        $this->assertSame(0, Project::accessibleBy($fresh)->count());
    }

    public function test_the_seeder_leaves_existing_data_alone_and_can_run_again()
    {
        $owner = User::factory()->create(); // user 1, e.g. your own account
        $mine = MoneyCategory::create(['name' => 'Food', 'type' => 'EXPENSE', 'description' => 'Mine', 'user_id' => $owner->id]);

        $this->seed(DemoSeeder::class);

        $demo = User::where('email', DemoSeeder::EMAIL)->firstOrFail();
        $this->assertNotSame($owner->id, $demo->id);
        $this->assertSame('Mine', $mine->fresh()->description);
        $this->assertSame(1, MoneyCategory::where('user_id', $owner->id)->count());

        $counts = fn () => [User::count(), MoneyCategory::count(), Project::count(), Passport::clientModel()::count()];
        $this->configurePasswordClient();
        $before = $counts();

        User::where('email', 'daniel@example.com')->update(['password' => bcrypt('changed')]);
        $this->seed(DemoSeeder::class);

        $this->assertSame($before, $counts(), 'running it again adds nothing');
        $this->assertTrue(auth()->guard('web')->validate(['email' => 'daniel@example.com', 'password' => DemoSeeder::PASSWORD]), 'passwords are reset');
    }

    public function test_the_seeder_refuses_to_run_outside_local()
    {
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);
        $this->runSeeder(DemoSeeder::class);
    }

    public function test_database_seeder_runs_the_demo_only_on_local()
    {
        $this->asLocal();
        $this->seed(DatabaseSeeder::class);
        $this->assertTrue(User::where('email', DemoSeeder::EMAIL)->exists());
    }

    public function test_database_seeder_never_replaces_existing_categories()
    {
        $this->app['env'] = 'production';
        $user = User::factory()->create();
        MoneyCategory::create(['name' => 'Mine', 'type' => 'EXPENSE', 'user_id' => $user->id]);

        $this->runSeeder(DatabaseSeeder::class);

        $this->assertSame(['Mine'], MoneyCategory::pluck('name')->all());
        $this->assertFalse(User::where('email', DemoSeeder::EMAIL)->exists());
    }

    /**
     * Run a seeder without db:seed, which asks for confirmation in production.
     */
    private function runSeeder(string $class): void
    {
        $this->app->make($class)->setContainer($this->app)->__invoke();
    }

    private function asLocal(): void
    {
        $this->app['env'] = 'local';
    }

    private function breakDatabase(): void
    {
        config([
            'database.connections.broken' => ['driver' => 'sqlite', 'database' => storage_path('framework/testing/missing.sqlite'), 'prefix' => ''],
            'database.default'            => 'broken',
        ]);
    }

    /**
     * Point the login at the client the seeder created, with a known secret.
     */
    private function configurePasswordClient(): void
    {
        $client = Passport::clientModel()::latest('id')->firstOrFail();
        $client->forceFill(['secret' => 'test-secret'])->save();

        config(['auth.passport_password_client_id' => $client->id, 'auth.passport_password_client_secret' => 'test-secret']);
    }
}
