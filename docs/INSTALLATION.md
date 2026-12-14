# Installation

PrintOrders is currently experimental alpha software.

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

Review config.php before enabling printing.

Configure the printer IPv4 address and restaurant name.

Verify the order status IDs against your own installation
before enabling automatic status updates.

## Worker

Run the following command using a supervised background
worker under the application user:

    php artisan printorders:manage work

For development, the command can be executed repeatedly:

    while true; do
        php artisan printorders:manage work
        sleep 2
    done

Run only one dedicated print worker.

## Available commands

    php artisan printorders:manage install
    php artisan printorders:manage work
    php artisan printorders:manage test
    php artisan printorders:manage list
    php artisan printorders:manage reprint ORDER_ID

The test command sends data directly to the configured printer.

## Known limitations

- Automatic retry and crash recovery are incomplete.
- TCP transmission does not confirm physical printing.
- Physical printer compatibility is not yet verified.
- Receipts currently use German labels and EUR.
- The administration interface is not yet available.

The renamed extension has not yet been integration-tested.
Do not install over an existing production deployment.
