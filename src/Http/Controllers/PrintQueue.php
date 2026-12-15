<?php

namespace PrintOrders\NetworkPrinting\Http\Controllers;

use Igniter\Admin\Classes\AdminController;
use Igniter\Admin\Facades\AdminMenu;
use Igniter\Admin\Facades\Template;
use PrintOrders\NetworkPrinting\Queue;

/**
 * Admin page /admin/printorders/networkprinting/print_queue
 *
 * Read-only list of print jobs with a per-state summary and a state filter.
 * No handler changes anything; reprint and resolution come as separate pages
 * with their own permissions.
 */
class PrintQueue extends AdminController
{
    public const PERMISSION = 'PrintOrders.NetworkPrinting.ViewQueue';

    protected null|string|array $requiredPermissions = self::PERMISSION;

    public function index(): void
    {
        AdminMenu::setContext('printorders_queue', 'tools');

        Template::setTitle('Print queue');
        Template::setHeading('Print queue');

        // Only values from the fixed state list reach the query.
        $state = (string)request()->query('state', '');
        if (!in_array($state, Queue::STATES, true)) {
            $state = '';
        }

        $page = (int)request()->query('page', 1);

        $result = Queue::page($state !== '' ? $state : null, $page);

        $this->vars['installed'] = Queue::installed();
        $this->vars['summary'] = Queue::summary();
        $this->vars['states'] = Queue::STATES;
        $this->vars['state'] = $state;
        $this->vars['jobs'] = $result['rows'];
        $this->vars['total'] = $result['total'];
        $this->vars['page'] = $result['page'];
        $this->vars['pages'] = $result['pages'];
        $user = $this->getUser();
        $this->vars['canReprint'] = (bool)($user && $user->hasPermission('PrintOrders.NetworkPrinting.Reprint'));
        $this->vars['reprintUrl'] = fn(int $orderId): string => admin_url('printorders/networkprinting/print_reprint?order='.$orderId);
        $this->vars['canResolve'] = (bool)($user && $user->hasPermission('PrintOrders.NetworkPrinting.ResolveJobs'));
        $this->vars['resolveUrl'] = fn(int $jobId): string => admin_url('printorders/networkprinting/print_resolve?job='.$jobId);
        $this->vars['pageUrl'] = fn(int $p): string => admin_url(
            'printorders/networkprinting/print_queue'
            .'?'.http_build_query(array_filter(['state' => $state, 'page' => $p > 1 ? $p : null]))
        );
    }
}
