<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MigrationPreflightTest extends TestCase
{
    use RefreshDatabase;

    public function test_preflight_passes_when_geo_analyses_table_is_absent(): void
    {
        Schema::dropIfExists('geo_analyses');

        $this->artisan('app:migrate-preflight')
            ->expectsOutputToContain('safe to continue')
            ->assertExitCode(0);
    }

    public function test_preflight_passes_when_table_and_migration_record_exist(): void
    {
        // RefreshDatabase has already migrated; geo_analyses and migration record exist.
        $this->assertTrue(Schema::hasTable('geo_analyses'));
        $this->assertTrue(
            DB::table('migrations')->where('migration', '2026_08_23_132200_create_geo_analyses_table')->exists()
        );

        $this->artisan('app:migrate-preflight')
            ->expectsOutputToContain('safe to continue')
            ->assertExitCode(0);
    }

    public function test_preflight_fails_when_table_exists_but_migration_record_is_missing(): void
    {
        $this->assertTrue(Schema::hasTable('geo_analyses'));

        DB::table('migrations')->where('migration', '2026_08_23_132200_create_geo_analyses_table')->delete();

        $this->artisan('app:migrate-preflight')
            ->expectsOutputToContain('migration record is missing')
            ->assertExitCode(1);
    }

    public function test_preflight_fails_when_table_exists_but_migrations_table_is_missing(): void
    {
        $this->assertTrue(Schema::hasTable('geo_analyses'));

        Schema::drop('migrations');

        $this->artisan('app:migrate-preflight')
            ->expectsOutputToContain('migration history is missing')
            ->assertExitCode(1);
    }
}
