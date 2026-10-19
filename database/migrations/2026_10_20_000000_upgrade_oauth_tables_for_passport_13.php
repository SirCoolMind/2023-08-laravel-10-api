<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/**
 * Passport 13:
 * - moves oauth_clients to the new schema (owner morph, redirect_uris, grant_types). With integer client ids this
 *   is required, otherwise a user whose id equals a client id gets 401 on token requests.
 * - hashes client secrets that are still stored in plain text (Passport now always compares hashes).
 * - drops oauth_personal_access_clients, which Passport no longer reads.
 */
return new class() extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('oauth_clients', 'user_id')) {
            $this->moveClientsToNewSchema();
        }

        DB::table('oauth_clients')->whereNotNull('secret')->orderBy('id')->each(function ($client) {
            if (!Hash::isHashed($client->secret)) {
                DB::table('oauth_clients')->where('id', $client->id)->update(['secret' => Hash::make($client->secret)]);
            }
        });

        Schema::dropIfExists('oauth_personal_access_clients');
    }

    public function down(): void
    {
        // Hashed secrets cannot be turned back into plain text; Passport 13 keeps reading the new columns.
    }

    private function moveClientsToNewSchema(): void
    {
        Schema::table('oauth_clients', function (Blueprint $table) {
            $table->nullableMorphs('owner');
            $table->text('redirect_uris')->nullable();
            $table->text('grant_types')->nullable();
        });

        $userModel = config('auth.providers.users.model');

        DB::table('oauth_clients')->orderBy('id')->each(function ($client) use ($userModel) {
            $redirectUris = array_values(array_filter(explode(',', (string) $client->redirect)));

            $grantTypes = array_keys(array_filter([
                'authorization_code' => !empty($redirectUris),
                'implicit'           => !empty($redirectUris),
                'client_credentials' => $client->secret !== null && $client->user_id === null && !$client->password_client && !$client->personal_access_client,
                'password'           => (bool) $client->password_client,
                'personal_access'    => (bool) $client->personal_access_client,
                'refresh_token'      => true,
            ]));

            DB::table('oauth_clients')->where('id', $client->id)->update([
                'owner_id'      => $client->user_id,
                'owner_type'    => $client->user_id ? $userModel : null,
                'redirect_uris' => json_encode($redirectUris),
                'grant_types'   => json_encode($grantTypes),
            ]);
        });

        Schema::table('oauth_clients', function (Blueprint $table) {
            $table->dropIndex(['user_id']);
        });

        Schema::table('oauth_clients', function (Blueprint $table) {
            $table->dropColumn(['user_id', 'redirect', 'personal_access_client', 'password_client']);
        });

        Schema::table('oauth_clients', function (Blueprint $table) {
            $table->text('redirect_uris')->nullable(false)->change();
            $table->text('grant_types')->nullable(false)->change();
        });
    }
};
