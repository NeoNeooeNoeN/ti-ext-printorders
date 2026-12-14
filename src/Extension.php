<?php

namespace PrintOrders\NetworkPrinting;

use Igniter\System\Classes\BaseExtension;
use Igniter\Cart\Models\Order;
use Illuminate\Support\Facades\Event;
use Illuminate\Console\Scheduling\Schedule;

class Extension extends BaseExtension
{
    public function register(): void
    {
        parent::register();

        $this->mergeConfigFrom(
            __DIR__.'/../config.php',
            'printorders'
        );

        $this->registerConsoleCommand(
            'printorders.manage',
            Manage::class
        );
    }

    public function boot(): void
    {
        Event::listen(
            'admin.order.paymentProcessed',
            function (Order $order): void {
                if (
                    !config('printorders.enabled', false)
                    || !$order->isCollectionType()
                    || !$order->isPaymentProcessed()
                    || $order->isCanceled()
                ) {
                    return;
                }

                try {
                    Printer::enqueue($order);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        );
    }

    public function registerSchedule(
        Schedule $schedule
    ): void {
        // Verarbeitung durch Docker-Printworker.
    }
}
