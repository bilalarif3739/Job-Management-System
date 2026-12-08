<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const QUEUE_COLUMNS = [
        'queue',
        'payload',
        'attempts',
        'reserved_at',
        'available_at',
        'created_at',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('jobs')) {
            return;
        }

        $columns = Schema::getColumnListing('jobs');
        if (\array_diff(self::QUEUE_COLUMNS, $columns) !== []) {
            throw new RuntimeException(
                'Cannot rename the existing jobs table: it does not match Laravel queue-table columns.',
            );
        }

        if (Schema::hasTable('queue_jobs')) {
            throw new RuntimeException(
                'Cannot rename the existing jobs table because queue_jobs already exists. Resolve the table conflict manually.',
            );
        }

        Schema::rename('jobs', 'queue_jobs');
    }

    public function down(): void
    {
        // Keep the queue table on queue_jobs so rolling back the portal schema does not break queue configuration.
    }
};
