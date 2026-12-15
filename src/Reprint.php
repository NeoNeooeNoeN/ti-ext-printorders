<?php

namespace PrintOrders\NetworkPrinting;

use Igniter\Cart\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * Manual reprint of an order receipt: the rules, shared by the admin page and the CLI.
 *
 * A reprint only creates a new manual print job. The worker prints it like any other job.
 * Manual jobs never schedule an automatic order status update (see Printer).
 */
class Reprint
{
    /** States in which a job for the same order is still in flight. */
    public const OPEN_STATES = ['pending', 'claimed', 'uncertain'];

    /**
     * Why an order cannot be reprinted right now, or null when it can.
     * Checks the same conditions as the worker, plus open jobs for the order.
     */
    public static function blocker(?Order $order): ?string
    {
        if (!$order) {
            return 'The order does not exist.';
        }
        if (!$order->isCollectionType()) {
            return 'Only collection orders are printed.';
        }
        if (!$order->isPaymentProcessed()) {
            return 'The order has not been placed completely.';
        }
        if (Printer::isOrderCanceled($order)) {
            return 'The order is canceled.';
        }
        if (!Queue::installed()) {
            return 'The print queue table does not exist yet.';
        }

        $open = DB::table(Printer::TABLE)
            ->where('order_id', $order->getKey())
            ->whereIn('state', self::OPEN_STATES)
            ->orderByDesc('id')
            ->first(['id', 'state']);

        if ($open) {
            return $open->state === 'uncertain'
                ? 'Job #'.$open->id.' for this order is uncertain: the receipt may already have been printed. Resolve it first.'
                : 'Job #'.$open->id.' for this order is still '.$open->state.'. Wait for it to finish.';
        }

        return null;
    }

    /** Previous jobs for the order, newest first, for the confirmation page. */
    public static function history(int $orderId): array
    {
        if (!Queue::installed()) {
            return [];
        }

        return DB::table(Printer::TABLE)
            ->where('order_id', $orderId)
            ->orderByDesc('id')
            ->limit(10)
            ->get(['id', 'dedup', 'state', 'attempts', 'printed_at', 'created_at', 'error'])
            ->all();
    }

    /**
     * Creates the manual job. Throws OrderNotPrintableException when a blocker exists,
     * so a caller can never skip the check. Returns the new job id.
     */
    public static function enqueue(?Order $order): int
    {
        if ($blocker = self::blocker($order)) {
            throw new OrderNotPrintableException($blocker);
        }

        $dedup = 'manual-'.bin2hex(random_bytes(16));

        DB::table(Printer::TABLE)->insert([
            'order_id' => $order->getKey(),
            'dedup' => $dedup,
            'state' => 'pending',
            'attempts' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (int)DB::table(Printer::TABLE)->where('dedup', $dedup)->value('id');
    }
}
