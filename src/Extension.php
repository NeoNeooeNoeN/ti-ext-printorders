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
                try {
                    if (
                        !Configuration::flag('enabled')
                        || !$order->isCollectionType()
                        || !$order->isPaymentProcessed()
                    ) {
                        return;
                    }

                    Printer::enqueue($order);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        );
    }

    public function registerPermissions(): array
    {
        return [
            'PrintOrders.NetworkPrinting.ManageSettings' => [
                'label' => 'Manage printer settings',
                'group' => 'PrintOrders',
            ],
            'PrintOrders.NetworkPrinting.ViewQueue' => [
                'label' => 'View print queue',
                'group' => 'PrintOrders',
            ],
            'PrintOrders.NetworkPrinting.TestPrint' => [
                'label' => 'Print test receipts',
                'group' => 'PrintOrders',
            ],
            'PrintOrders.NetworkPrinting.Reprint' => [
                'label' => 'Reprint order receipts',
                'group' => 'PrintOrders',
            ],
            'PrintOrders.NetworkPrinting.ResolveJobs' => [
                'label' => 'Resolve uncertain print jobs',
                'group' => 'PrintOrders',
            ],
        ];
    }

    public function registerNavigation(): array
    {
        return [
            'tools' => [
                'child' => [
                    'printorders' => [
                        'priority' => 50,
                        'class' => 'printorders',
                        'href' => admin_url('printorders/networkprinting/printer_tools'),
                        'title' => 'PrintOrders',
                        'permission' => 'PrintOrders.NetworkPrinting.TestPrint',
                    ],
                    'printorders_queue' => [
                        'priority' => 51,
                        'class' => 'printorders_queue',
                        'href' => admin_url('printorders/networkprinting/print_queue'),
                        'title' => 'Print queue',
                        'permission' => 'PrintOrders.NetworkPrinting.ViewQueue',
                    ],
                ],
            ],
        ];
    }

    public function registerSchedule(
        Schedule $schedule
    ): void {
        // Verarbeitung durch Docker-Printworker.
    }

    public function registerSettings(): array
    {
        return [
            'settings' => [
                'label' => 'PrintOrders',
                'description' => 'Configure automatic network receipt printing.',
                'icon' => 'fa fa-print',
                'model' => \PrintOrders\NetworkPrinting\Models\Settings::class,
                'request' => \PrintOrders\NetworkPrinting\Http\Requests\SettingsRequest::class,
                'permissions' => [
                    'PrintOrders.NetworkPrinting.ManageSettings',
                ],
                'priority' => 700,
            ],
        ];
    }

}
