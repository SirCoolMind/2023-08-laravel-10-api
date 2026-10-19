<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\Client;
use Tests\TestCase;

/**
 * An install that ran Passport 12 has the old oauth_clients columns and a plain-text secret.
 */
class PassportUpgradeMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_passport_12_password_client_keeps_working_after_the_upgrade()
    {
        $this->recreatePassport12ClientsTable();

        DB::table('oauth_clients')->insert([
            'id'                     => 1,
            'user_id'                => null,
            'name'                   => 'Laravel Password Grant Client',
            'secret'                 => 'plain-text-secret',
            'provider'               => 'users',
            'redirect'               => 'http://localhost',
            'personal_access_client' => false,
            'password_client'        => true,
            'revoked'                => false,
        ]);
        Schema::create('oauth_personal_access_clients', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('client_id');
            $table->timestamps();
        });

        (require database_path('migrations/2026_10_20_000000_upgrade_oauth_tables_for_passport_13.php'))->up();

        $this->assertFalse(Schema::hasColumn('oauth_clients', 'password_client'));
        $this->assertFalse(Schema::hasTable('oauth_personal_access_clients'));

        $client = Client::findOrFail(1);
        $this->assertTrue($client->hasGrantType('password'));
        $this->assertFalse($client->hasGrantType('client_credentials'));
        $this->assertSame(['http://localhost'], $client->redirect_uris);
        $this->assertTrue(Hash::check('plain-text-secret', $client->secret));

        // Running it again must not hash the hash.
        (require database_path('migrations/2026_10_20_000000_upgrade_oauth_tables_for_passport_13.php'))->up();
        $this->assertTrue(Hash::check('plain-text-secret', Client::findOrFail(1)->secret));

        config([
            'auth.passport_password_client_id'     => 1,
            'auth.passport_password_client_secret' => 'plain-text-secret',
        ]);
        $user = User::factory()->create(['password' => 'password']);

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonStructure(['data' => ['token', 'refresh_token']]);
    }

    private function recreatePassport12ClientsTable(): void
    {
        Schema::drop('oauth_clients');
        Schema::create('oauth_clients', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('name');
            $table->string('secret', 100)->nullable();
            $table->string('provider')->nullable();
            $table->text('redirect');
            $table->boolean('personal_access_client');
            $table->boolean('password_client');
            $table->boolean('revoked');
            $table->timestamps();
        });
    }
}
