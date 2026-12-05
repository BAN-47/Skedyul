<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PruneActivityLogs extends Command
{
    protected $signature = 'activity-logs:prune';

    protected $description = 'Delete activity log entries older than the 12-month retention period';

    private const RETENTION_MONTHS = 12;
    private const DELETE_BATCH_SIZE = 500;

    public function handle(): int
    {
        $cutoff = now()->subMonths(self::RETENTION_MONTHS);
        $deleted = [
            'audit_log' => $this->deleteOldRows('audit_log', 'al_id', 'al_created_at', $cutoff),
            'database_activity_log' => $this->deleteOldRows('database_activity_log', 'dal_id', 'dal_created_at', $cutoff),
        ];

        $this->info('Removed old activity entries before ' . $cutoff->toDateTimeString() . ':');
        $this->line('User activity logs: ' . $deleted['audit_log']);
        $this->line('Direct database activity logs: ' . $deleted['database_activity_log']);

        return self::SUCCESS;
    }

    private function deleteOldRows(string $table, string $idColumn, string $createdAtColumn, $cutoff): int
    {
        if (!Schema::hasTable($table) || !Schema::hasColumn($table, $createdAtColumn)) {
            return 0;
        }

        $deleted = 0;
        do {
            $ids = DB::table($table)
                ->where($createdAtColumn, '<', $cutoff)
                ->orderBy($idColumn)
                ->limit(self::DELETE_BATCH_SIZE)
                ->pluck($idColumn);

            if ($ids->isEmpty()) {
                break;
            }

            $deleted += DB::table($table)->whereIn($idColumn, $ids)->delete();
        } while ($ids->count() === self::DELETE_BATCH_SIZE);

        return $deleted;
    }
}
