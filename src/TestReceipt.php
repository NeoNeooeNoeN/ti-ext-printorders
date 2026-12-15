<?php

namespace PrintOrders\NetworkPrinting;

/**
 * Test receipt shared by the CLI command and the admin page.
 *
 * It only talks to the printer: no print job, no order, no status change
 * and no mail are created.
 */
class TestReceipt
{
    public static function text(): string
    {
        return "PRINTORDERS\nTESTBON\nÄÖÜ äöü ß €\n";
    }

    /**
     * Sends the test receipt to the printer of the saved configuration.
     *
     * $connected is called once the TCP connection is open and before the
     * first byte is written. A failure after that point means the
     * transmission state is unknown.
     */
    public static function send(?callable $connected = null): void
    {
        Printer::send(
            self::text(),
            $connected ?? static function (): void {}
        );
    }
}
