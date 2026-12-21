<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MigratePreflight extends Command
{
    protected $signature = 'app:migrate-preflight';

    protected $description = 'Abort startup migrations when an existing database is in a dangerous migration-history state.';

    public const TARGET_MIGRATION = '2026_08_23_132200_create_geo_analyses_table';

    public function handle(): int
    {
        $targetTable = 'geo_analyses';
        $migrationsTable = 'migrations';

        if (! Schema::hasTable($targetTable)) {
            $this->info('Migration preflight: geo_analyses table not present; safe to continue.');

            return self::SUCCESS;
        }

        if (! Schema::hasTable($migrationsTable)) {
            $this->error('Migration preflight failed: existing application tables were found but migration history is missing. Startup migrations aborted to protect data.');

            return self::FAILURE;
        }

        $recordExists = DB::table($migrationsTable)
            ->where('migration', self::TARGET_MIGRATION)
            ->exists();

        if (! $recordExists) {
            $this->error('Migration preflight failed: geo_analyses exists but its migration record is missing. Startup migrations aborted to prevent destructive replay. Reconcile migration history with explicit authorization.');

            return self::FAILURE;
        }

        $this->info('Migration preflight: migration history is consistent; safe to continue.');

        return self::SUCCESS;
    }
}
