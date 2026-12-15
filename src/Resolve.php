<?php

namespace PrintOrders\NetworkPrinting;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Manual resolution of uncertain print jobs. Shared by the admin page and the CLI.
 *
 * An uncertain job means: the TCP transmission may have started, nobody knows whether
 * paper came out. Only a person at the printer can tell. The two outcomes:
 *   printed      the receipt is on paper: job becomes "sent" like a normal success,
 *                including the delayed status update for automatic jobs.
 *   not_printed  nothing came out: job becomes "failed" so that a reprint is possible.
 * A job is never reset to "pending" here; that would reprint without anyone checking.
 */
class Resolve
{
    public const PRINTED = 'printed';

    public const NOT_PRINTED = 'not_printed';

    public const OUTCOMES = [self::PRINTED, self::NOT_PRINTED];

    /** Seconds after the last change during which a transmission may still be running. */
    public const SETTLE_SECONDS = 120;

    public static function schemaReady(): bool
    {
        return Schema::hasTable(Printer::TABLE)
            && Schema::hasColumn(Printer::TABLE, 'resolved_at')
            && Schema::hasColumn(Printer::TABLE, 'resolved_by');
    }

    /** Why the job cannot be resolved right now, or null when it can. */
    public static function blocker(?object $job): ?string
    {
        if (!$job) {
            return 'The print job does not exist.';
        }
        if (!self::schemaReady()) {
            return 'The print queue table is missing the resolution columns. Run php artisan printorders:manage install.';
        }
        if ($job->state !== 'uncertain') {
            return 'Job #'.$job->id.' is '.$job->state.', not uncertain.';
        }
        if (!empty($job->claim_token)) {
            // Timestamp difference: Carbon 3's diffInSeconds() is signed and would turn a past date negative.
            $age = $job->updated_at ? now()->getTimestamp() - \Carbon\Carbon::parse($job->updated_at, config('app.timezone'))->getTimestamp() : 0;
            if ($age < self::SETTLE_SECONDS) {
                return 'The transmission of job #'.$job->id.' may still be running. Wait '.(self::SETTLE_SECONDS - (int)$age).' seconds and reload.';
            }
        }

        return null;
    }

    /**
     * Applies the outcome. Locks the row, re-checks the state, writes who resolved it and when.
     * Throws OrderNotPrintableException with the blocker text when the job cannot be resolved.
     * Returns the new state.
     */
    public static function apply(int $jobId, string $outcome, int $userId): string
    {
        if (!in_array($outcome, self::OUTCOMES, true)) {
            throw new \InvalidArgumentException('Unknown outcome: '.$outcome);
        }

        return DB::transaction(function () use ($jobId, $outcome, $userId): string {
            $job = DB::table(Printer::TABLE)->where('id', $jobId)->lockForUpdate()->first();

            if ($blocker = self::blocker($job)) {
                throw new OrderNotPrintableException($blocker);
            }

            $now = now();
            $automatic = str_starts_with((string)$job->dedup, 'auto-');

            if ($outcome === self::PRINTED) {
                $schedule = false;
                $delay = 0;
                try {
                    $schedule = $automatic && Configuration::flag('auto_status');
                    $delay = $schedule ? Configuration::statusDelay() : 0;
                } catch (ConfigurationException) {
                    // Invalid status configuration: no automatic status update, same as the worker.
                    $schedule = false;
                }

                $fields = [
                    'state' => 'sent',
                    'error' => null,
                    'printed_at' => $job->printed_at ?: $now,
                    'status_due_at' => $schedule ? $now->copy()->addMinutes($delay) : null,
                ];
                $newState = 'sent';
            } else {
                $fields = [
                    'state' => 'failed',
                    'error' => 'Resolved manually: not printed',
                    'status_due_at' => null,
                ];
                $newState = 'failed';
            }

            DB::table(Printer::TABLE)->where('id', $jobId)->where('state', 'uncertain')->update($fields + [
                'claim_token' => null,
                'claimed_at' => null,
                'next_attempt_at' => null,
                'resolved_at' => $now,
                'resolved_by' => $userId,
                'updated_at' => $now,
            ]);

            return $newState;
        });
    }
}
