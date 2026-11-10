<?php

namespace App\Http\Controllers;

use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Backend and database check for the login page.
 *
 * Everywhere: {status: ok} or 503 {status: down}, nothing more.
 * On APP_ENV=local it also reports the database state and, once seeded, the demo personas.
 */
class HealthzController extends Controller
{
    public const NOT_CONNECTED = 'not_connected';

    public const NOT_READY = 'not_ready';

    public const READY = 'ready';

    public function __invoke(): JsonResponse
    {
        try {
            DB::select('select 1');
        } catch (Throwable) {
            return response()->json($this->withLocalDetails(['status' => 'down'], self::NOT_CONNECTED), 503);
        }

        return response()->json($this->withLocalDetails(['status' => 'ok']));
    }

    private function withLocalDetails(array $body, ?string $database = null): array
    {
        if (!app()->isLocal()) {
            return $body;
        }

        $database ??= $this->isReady() ? self::READY : self::NOT_READY;

        return [
            ...$body,
            'env'      => 'local',
            'database' => $database,
            'personas' => $database === self::READY ? DemoSeeder::personas() : [],
        ];
    }

    /**
     * Every migration has run and every persona exists.
     */
    private function isReady(): bool
    {
        try {
            $migrator = app('migrator');

            if (!$migrator->repositoryExists()) {
                return false;
            }

            $files = $migrator->getMigrationFiles([database_path('migrations'), ...$migrator->paths()]);

            if (array_diff(array_keys($files), $migrator->getRepository()->getRan())) {
                return false;
            }

            return User::whereIn('email', array_keys(DemoSeeder::PERSONAS))->count() === count(DemoSeeder::PERSONAS);
        } catch (Throwable) {
            return false;
        }
    }
}
