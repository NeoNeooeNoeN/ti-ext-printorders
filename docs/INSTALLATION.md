# Installation

PrintOrders 0.5.0-alpha is experimental software.
Use an isolated development environment.

## Requirements

- TastyIgniter 4.6
- TastyIgniter Cart 4.9
- PHP 8.3 or compatible
- PHP iconv and mbstring extensions
- ESC/POS-compatible network printer

## Manual installation

Place the extension files in:

    extensions/printorders/networkprinting/

From the TastyIgniter application directory, run:

    php artisan optimize:clear
    php artisan printorders:manage install

Printing and automatic status updates are disabled by default.

## Upgrading from 0.4.0-alpha

1. Stop the print worker.
2. Back up the database, extension files and configuration.
3. Replace the extension files with the new version.
4. Review and restore the required configuration values.
5. Run the following commands:

       php artisan optimize:clear
       php artisan printorders:manage install
       php artisan printorders:manage check

6. Review existing print jobs before restarting the worker.

The install command adds missing database columns.
Existing print jobs are preserved.

Legacy interrupted claims may require manual review.

Do not run the public extension alongside another extension
using the same PrintOrders command or configuration namespace.

## Configuration

Review config.php before enabling printing.

| Setting | Description |
| --- | --- |
| enabled | Enable automatic printing |
| host | Printer IPv4 address |
| port | TCP port, normally 9100 |
| restaurant_name | Restaurant name on receipts |
| auto_status | Enable automatic order status updates |
| status | Target order status ID |
| status_delay_minutes | Delay after successful transmission |
| source_statuses | Eligible source order status IDs |
| notify_customer | Enable status notification requests |

Boolean settings must use actual PHP true or false values,
not strings such as "true" or "false".

Verify all order status IDs against your own installation.
Automatic status updates are disabled by default.

After configuration changes, run:

    php artisan optimize:clear
    php artisan printorders:manage check

Resolve configuration errors before starting the worker.

## Worker

Run the following command using a supervised background
worker under the application user:

    php artisan printorders:manage work

Each invocation processes a limited batch of eligible print jobs
and status updates, then exits. Schedule repeated invocations
for continuous processing.

For development, the command can be executed repeatedly:

    while true; do
        php artisan printorders:manage work
        sleep 2
    done

One dedicated worker is recommended.
Atomic job claims protect against concurrent job processing.

## Available commands

    php artisan printorders:manage install
    php artisan printorders:manage check
    php artisan printorders:manage work
    php artisan printorders:manage test
    php artisan printorders:manage list
    php artisan printorders:manage reprint ORDER_ID

The test command sends data directly to the configured printer.
It is an explicit manual action, independent of automatic printing.

The reprint command creates a manual print job.
Manual reprints do not schedule automatic order status updates.

## Print job states

| State | Meaning |
| --- | --- |
| pending | Waiting for processing or retry |
| claimed | Temporarily owned by a worker |
| sent | TCP transmission completed |
| uncertain | Transmission may have occurred; manual review required |
| failed | Print preparation failed |
| skipped | Order is no longer eligible for printing |

The sent state does not confirm that paper was printed.

## Retry and recovery

Failed printer connections are retried using these delays:

| Failed attempt | Retry delay |
| --- | --- |
| 1 | 10 seconds |
| 2 | 30 seconds |
| 3 | 60 seconds |
| 4 | 120 seconds |
| 5 and later | 300 seconds |

Retries continue while the order remains eligible.

Stale valid claims can be recovered after 120 seconds.
Incomplete claims are treated conservatively.

Once transmission may have started, automatic reprinting
is prevented to reduce duplicate receipts.

Review uncertain jobs manually before requesting a reprint.
Check whether the original receipt was actually printed.

Do not reset uncertain jobs to pending automatically.

## Automatic status updates

Automatic status updates are scheduled after successful
transmission of an automatic print job.

Manual reprints do not schedule additional status updates.

Canceled, missing or otherwise ineligible orders are not
automatically advanced.

Status update failures are retried independently of printing.

Jobs printed while automatic status updates are disabled
or the auto_status flag is invalid are not retroactively
scheduled for status updates.

The status_done_at timestamp indicates that status processing
has finished, including cases where an order was ineligible
for an automatic status change.

## Known limitations

- TCP transmission does not confirm physical printing.
- Physical printer compatibility is not yet verified.
- Missed order events are not automatically reconciled.
- Uncertain jobs require manual review.
- Cancellation after final validation cannot reliably prevent printing.
- Notification side effects during transaction failures need further testing.
- Receipts currently use German labels and EUR.
- The administration interface is not yet available.

Do not install over an existing production deployment.
