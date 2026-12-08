<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class QueueJobsTableConflictTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');

        Schema::connection('sqlite')->create('users', function (Blueprint $table): void {
            $table->id();
        });
        Schema::connection('sqlite')->create('companies', function (Blueprint $table): void {
            $table->id();
        });
        Schema::connection('sqlite')->create('categories', function (Blueprint $table): void {
            $table->id();
        });
    }

    public function test_laravel_queue_table_is_renamed_without_losing_queued_jobs(): void
    {
        Schema::connection('sqlite')->create('jobs', function (Blueprint $table): void {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => '{"job":"queued-mail"}',
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => 100,
            'created_at' => 100,
        ]);

        $queueRenameMigration = require database_path('migrations/2026_12_02_000017_rename_laravel_queue_jobs_table.php');
        $queueRenameMigration->up();
        $this->assertSame('{"job":"queued-mail"}', DB::table('queue_jobs')->value('payload'));

        $portalJobsMigration = require database_path('migrations/2026_12_02_000018_create_jobs_table.php');
        $portalJobsMigration->up();

        $this->assertTrue(Schema::hasColumn('jobs', 'employer_id'));
        $this->assertSame('{"job":"queued-mail"}', DB::table('queue_jobs')->value('payload'));
    }

    public function test_migration_refuses_to_rename_an_unrecognized_jobs_table(): void
    {
        Schema::connection('sqlite')->create('jobs', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
        });

        $queueRenameMigration = require database_path('migrations/2026_12_02_000017_rename_laravel_queue_jobs_table.php');

        try {
            $queueRenameMigration->up();
            $this->fail('The migration should not rename a non-queue jobs table.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('does not match Laravel queue-table columns', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasTable('jobs'));
        $this->assertFalse(Schema::hasTable('queue_jobs'));
    }
}
