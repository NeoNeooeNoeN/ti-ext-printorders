<?php

namespace PrintOrders\NetworkPrinting;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only access to the print queue for the admin page and the CLI.
 * Nothing in here changes a job.
 */
class Queue
{
    public const STATES = ['pending', 'claimed', 'sent', 'uncertain', 'failed', 'skipped'];

    public const PER_PAGE = 50;

    public static function installed(): bool
    {
        return Schema::hasTable(Printer::TABLE);
    }

    /** Number of jobs per state, every state present (0 when none). */
    public static function summary(): array
    {
        $counts = array_fill_keys(self::STATES, 0);

        if (!self::installed()) {
            return $counts;
        }

        $rows = DB::table(Printer::TABLE)
            ->selectRaw('state, count(*) as n')
            ->groupBy('state')
            ->pluck('n', 'state');

        foreach ($rows as $state => $n) {
            $counts[(string)$state] = (int)$n;
        }

        return $counts;
    }

    /**
     * One page of jobs, newest first. The order row is joined so the page can
     * show date, time and status of the order without a second query.
     *
     * @return array{rows: array<int, object>, total: int, page: int, pages: int}
     */
    public static function page(?string $state, int $page, int $perPage = self::PER_PAGE): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(200, $perPage));

        if (!self::installed()) {
            return ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1];
        }

        $query = DB::table(Printer::TABLE.' as j')
            ->leftJoin('orders as o', 'o.order_id', '=', 'j.order_id')
            ->leftJoin('statuses as s', 's.status_id', '=', 'o.status_id');

        if ($state !== null && in_array($state, self::STATES, true)) {
            $query->where('j.state', $state);
        }

        $total = (clone $query)->count();
        $pages = max(1, (int)ceil($total / $perPage));
        $page = min($page, $pages);

        $columns = [];
        if (Schema::hasColumn(Printer::TABLE, 'resolved_at')) {
            $columns = ['j.resolved_at', 'j.resolved_by'];
        }

        $rows = $query
            ->orderByDesc('j.id')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get([
                'j.id', 'j.order_id', 'j.dedup', 'j.state', 'j.attempts', 'j.error',
                'j.next_attempt_at', 'j.claimed_at', 'j.printed_at',
                'j.status_due_at', 'j.status_done_at', 'j.status_retry_at', 'j.status_attempts',
                'j.created_at', 'j.updated_at', 'j.claim_token',
                'o.order_date', 'o.order_time', 'o.order_type', 's.status_name',
                ...$columns,
            ])
            ->all();

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** Whether a job was created by hand (reprint) rather than by the order event. */
    public static function isManual(object $job): bool
    {
        return str_starts_with((string)$job->dedup, 'manual-');
    }
}
