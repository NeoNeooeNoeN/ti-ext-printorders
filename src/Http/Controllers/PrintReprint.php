<?php

namespace PrintOrders\NetworkPrinting\Http\Controllers;

use Igniter\Admin\Classes\AdminController;
use Igniter\Admin\Facades\AdminMenu;
use Igniter\Admin\Facades\Template;
use Igniter\Cart\Models\Order;
use Igniter\Flame\Exception\FlashException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\RateLimiter;
use PrintOrders\NetworkPrinting\OrderNotPrintableException;
use PrintOrders\NetworkPrinting\Reprint;

/**
 * Admin page /admin/printorders/networkprinting/print_reprint?order=ID
 *
 * Shows the order, its previous print jobs and the reason when a reprint is
 * not possible. The POST handler creates one manual print job. Nothing is
 * sent to the printer here; the worker does that.
 */
class PrintReprint extends AdminController
{
    public const PERMISSION = 'PrintOrders.NetworkPrinting.Reprint';

    /** Seconds a user has to wait between two reprint requests. */
    public const THROTTLE_SECONDS = 5;

    protected null|string|array $requiredPermissions = self::PERMISSION;

    /** Handlers must never run as plain GET page actions. */
    protected array $guarded = ['index_onReprint'];

    public function index(): void
    {
        AdminMenu::setContext('printorders_queue', 'tools');

        Template::setTitle('Reprint receipt');
        Template::setHeading('Reprint receipt');

        $orderId = (int)request()->query('order', 0);
        $order = $orderId > 0 ? Order::find($orderId) : null;

        $this->vars['orderId'] = $orderId;
        $this->vars['order'] = $order;
        $this->vars['blocker'] = Reprint::blocker($order);
        $this->vars['history'] = $orderId > 0 ? Reprint::history($orderId) : [];
        $this->vars['queueUrl'] = admin_url('printorders/networkprinting/print_queue');
    }

    public function index_onReprint(): RedirectResponse
    {
        throw_unless(
            request()->isMethod('POST'),
            new FlashException(lang('igniter::admin.alert_user_restricted'))
        );

        // Checked here again: the page permission must never be the only guard.
        $user = $this->getUser();

        throw_unless(
            $user && $user->hasPermission(self::PERMISSION),
            new FlashException(lang('igniter::admin.alert_user_restricted'))
        );

        // The order id comes from the POST body, not from the query string.
        $orderId = (int)request()->post('order_id', 0);
        $back = admin_url('printorders/networkprinting/print_reprint?order='.$orderId);

        $key = 'printorders-reprint:'.$user->getKey();

        if (RateLimiter::tooManyAttempts($key, 1)) {
            flash()->warning('Please wait a few seconds before requesting another reprint.');

            return redirect($back);
        }

        RateLimiter::hit($key, self::THROTTLE_SECONDS);

        try {
            $order = $orderId > 0 ? Order::find($orderId) : null;
            $jobId = Reprint::enqueue($order);

            flash()->success(
                'Print job #'.$jobId.' for order #'.$orderId.' was queued. '
                .'The worker prints it as soon as it runs; the order status is not changed.'
            );

            return redirect(admin_url('printorders/networkprinting/print_queue'));
        } catch (OrderNotPrintableException $e) {
            flash()->danger('No reprint: '.$e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            flash()->danger('The reprint could not be queued.');
        }

        return redirect($back);
    }
}
