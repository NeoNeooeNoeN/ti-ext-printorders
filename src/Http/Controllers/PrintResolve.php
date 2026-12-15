<?php

namespace PrintOrders\NetworkPrinting\Http\Controllers;

use Igniter\Admin\Classes\AdminController;
use Igniter\Admin\Facades\AdminMenu;
use Igniter\Admin\Facades\Template;
use Igniter\Flame\Exception\FlashException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use PrintOrders\NetworkPrinting\OrderNotPrintableException;
use PrintOrders\NetworkPrinting\Printer;
use PrintOrders\NetworkPrinting\Resolve;

/**
 * Admin page /admin/printorders/networkprinting/print_resolve?job=ID
 *
 * One uncertain job, two explicit outcomes: printed or not printed.
 * Nothing is sent to the printer and no job is reset to pending.
 */
class PrintResolve extends AdminController
{
    public const PERMISSION = 'PrintOrders.NetworkPrinting.ResolveJobs';

    public const THROTTLE_SECONDS = 5;

    protected null|string|array $requiredPermissions = self::PERMISSION;

    /** Handlers must never run as plain GET page actions. */
    protected array $guarded = ['index_onMarkPrinted', 'index_onMarkNotPrinted'];

    public function index(): void
    {
        AdminMenu::setContext('printorders_queue', 'tools');

        Template::setTitle('Resolve print job');
        Template::setHeading('Resolve print job');

        $jobId = (int)request()->query('job', 0);
        $job = $jobId > 0 && Schema::hasTable(Printer::TABLE)
            ? DB::table(Printer::TABLE.' as j')
                ->leftJoin('orders as o', 'o.order_id', '=', 'j.order_id')
                ->leftJoin('statuses as s', 's.status_id', '=', 'o.status_id')
                ->where('j.id', $jobId)
                ->first(['j.*', 'o.order_date', 'o.order_time', 'o.order_type', 's.status_name'])
            : null;

        $this->vars['jobId'] = $jobId;
        $this->vars['job'] = $job;
        $this->vars['blocker'] = Resolve::blocker($job);
        $this->vars['queueUrl'] = admin_url('printorders/networkprinting/print_queue?state=uncertain');
    }

    public function index_onMarkPrinted(): RedirectResponse
    {
        return $this->resolve(Resolve::PRINTED);
    }

    public function index_onMarkNotPrinted(): RedirectResponse
    {
        return $this->resolve(Resolve::NOT_PRINTED);
    }

    private function resolve(string $outcome): RedirectResponse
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

        // The job id comes from the POST body, not from the query string.
        $jobId = (int)request()->post('job_id', 0);
        $back = admin_url('printorders/networkprinting/print_resolve?job='.$jobId);

        $key = 'printorders-resolve:'.$user->getKey();

        if (RateLimiter::tooManyAttempts($key, 1)) {
            flash()->warning('Please wait a few seconds before resolving another job.');

            return redirect($back);
        }

        RateLimiter::hit($key, self::THROTTLE_SECONDS);

        try {
            $state = Resolve::apply($jobId, $outcome, (int)$user->getKey());

            flash()->success(
                'Job #'.$jobId.' was resolved as '.($outcome === Resolve::PRINTED ? 'printed' : 'not printed')
                .' and is now '.$state.'.'
                .($state === 'failed' ? ' A reprint is possible from the queue.' : '')
            );

            return redirect(admin_url('printorders/networkprinting/print_queue?state=uncertain'));
        } catch (OrderNotPrintableException $e) {
            flash()->danger('Not resolved: '.$e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            flash()->danger('The job could not be resolved.');
        }

        return redirect($back);
    }
}
