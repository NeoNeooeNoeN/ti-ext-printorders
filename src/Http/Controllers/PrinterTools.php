<?php

namespace PrintOrders\NetworkPrinting\Http\Controllers;

use Igniter\Admin\Classes\AdminController;
use Igniter\Admin\Facades\AdminMenu;
use Igniter\Admin\Facades\Template;
use Igniter\Flame\Exception\FlashException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\RateLimiter;
use PrintOrders\NetworkPrinting\Configuration;
use PrintOrders\NetworkPrinting\ConfigurationException;
use PrintOrders\NetworkPrinting\PrinterConnectionException;
use PrintOrders\NetworkPrinting\TestReceipt;

/**
 * Admin page /admin/printorders/networkprinting/printer_tools
 *
 * Sends a test receipt to the printer of the SAVED configuration.
 * Independent of the "enabled" switch of automatic printing.
 */
class PrinterTools extends AdminController
{
    public const PERMISSION = 'PrintOrders.NetworkPrinting.TestPrint';

    /** Seconds a user has to wait between two test receipts. */
    public const THROTTLE_SECONDS = 5;

    protected null|string|array $requiredPermissions = self::PERMISSION;

    /**
     * The core accepts every public controller method as a page action,
     * so /printer_tools/index_onTestPrint would run the handler on a plain
     * GET request without a CSRF token. Guarded methods are rejected as
     * page actions and stay available as AJAX/POST handlers.
     */
    protected array $guarded = ['index_onTestPrint'];

    public function index(): void
    {
        AdminMenu::setContext('printorders', 'tools');

        Template::setTitle('PrintOrders');
        Template::setHeading('PrintOrders');

        $host = null;
        $port = null;
        $configValid = false;

        try {
            $host = Configuration::host();
            $port = Configuration::port();
            $configValid = true;
        } catch (ConfigurationException) {
            // Shown as "invalid configuration" in the view.
        }

        $automaticPrinting = null;

        try {
            $automaticPrinting = Configuration::flag('enabled');
        } catch (ConfigurationException) {
            // Shown as "unknown" in the view.
        }

        $this->vars['printerHost'] = $host;
        $this->vars['printerPort'] = $port;
        $this->vars['configValid'] = $configValid;
        $this->vars['automaticPrinting'] = $automaticPrinting;
    }

    public function index_onTestPrint(): RedirectResponse
    {
        // The core dispatches handlers without looking at the HTTP method.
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

        $key = 'printorders-testprint:'.$user->getKey();

        if (RateLimiter::tooManyAttempts($key, 1)) {
            flash()->warning(
                'Please wait a few seconds before sending another test receipt.'
            );

            return $this->redirectBack();
        }

        RateLimiter::hit($key, self::THROTTLE_SECONDS);

        $connected = false;

        try {
            // Host and port come from the saved configuration only.
            // Nothing from the request reaches the printer connection.
            TestReceipt::send(function () use (&$connected): void {
                $connected = true;
            });

            flash()->success(
                'Test data was sent to the printer. Check the paper output: '
                .'a successful connection does not prove that paper was printed.'
            );
        } catch (ConfigurationException) {
            flash()->danger(
                'The printer configuration is incomplete or invalid. No data was sent.'
            );
        } catch (PrinterConnectionException) {
            flash()->danger('The printer is unreachable. No data was sent.');
        } catch (\Throwable $e) {
            report($e);

            flash()->danger($connected
                ? 'The transmission was interrupted. Check the printer before trying again.'
                : 'The test receipt could not be prepared. No data was sent.');
        }

        return $this->redirectBack();
    }
}
