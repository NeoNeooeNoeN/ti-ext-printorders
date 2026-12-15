<?php

namespace PrintOrders\NetworkPrinting;

use Igniter\Admin\Models\Status;
use PrintOrders\NetworkPrinting\Models\Settings;
use RuntimeException;

class Configuration
{
    public static function get(
        string $name,
        mixed $default = null
    ): mixed {
        return Settings::get(
            $name,
            config('printorders.'.$name, $default)
        );
    }

    public static function flag(string $name): bool
    {
        $value = self::get($name, false);

        if (!is_bool($value)) {
            throw new ConfigurationException(
                'Invalid boolean configuration: '.$name
            );
        }

        return $value;
    }

    public static function integer(
        mixed $value,
        string $name,
        int $min,
        int $max = PHP_INT_MAX
    ): int {
        $number = is_bool($value)
            ? false
            : filter_var(
                $value,
                FILTER_VALIDATE_INT,
                [
                    'options' => [
                        'min_range' => $min,
                        'max_range' => $max,
                    ],
                ]
            );

        if ($number === false) {
            throw new ConfigurationException(
                'Invalid configuration: '.$name
            );
        }

        return $number;
    }

    public static function host(): string
    {
        $host = self::get('host');

        if (!is_string($host)
            || !filter_var(
                $host,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_IPV4
            )) {
            throw new ConfigurationException(
                'Invalid printer IPv4 address'
            );
        }

        return $host;
    }

    public static function port(): int
    {
        return self::integer(
            self::get('port', 9100),
            'port',
            1,
            65535
        );
    }

    public static function orderStatus(
        mixed $value,
        string $name
    ): int {
        $id = self::integer($value, $name, 1);

        if (!Status::query()
            ->isForOrder()
            ->whereKey($id)
            ->exists()) {
            throw new ConfigurationException(
                'Invalid order status: '.$name
            );
        }

        return $id;
    }

    public static function canceledStatus(): int
    {
        return self::orderStatus(
            setting('canceled_order_status'),
            'canceled_order_status'
        );
    }

    public static function validatePrinting(): void
    {
        self::host();
        self::port();
        self::canceledStatus();
    }

    public static function statusDelay(): int
    {
        return self::integer(
            self::get('status_delay_minutes', 5),
            'status_delay_minutes',
            0,
            1440
        );
    }

    public static function printingStatusDelay(): int
    {
        try {
            return self::statusDelay();
        } catch (RuntimeException $e) {
            return 5;
        }
    }

    public static function sourceStatuses(): array
    {
        $sources = self::get('source_statuses');

        if (!is_array($sources) || $sources === []) {
            throw new ConfigurationException(
                'Source statuses must be a non-empty array'
            );
        }

        return array_values(array_unique(array_map(
            fn ($source) => self::integer(
                $source,
                'source_statuses',
                1
            ),
            $sources
        )));
    }

    public static function validateStatuses(): void
    {
        if (!Configuration::flag('auto_status')) {
            return;
        }

        self::flag('notify_customer');

        $canceled = self::canceledStatus();

        $target = self::orderStatus(
            self::get('status'),
            'status'
        );

        if ($target === $canceled) {
            throw new ConfigurationException(
                'Target status must not be canceled status'
            );
        }

        self::statusDelay();

        $sources = self::get('source_statuses');

        if (!is_array($sources) || $sources === []) {
            throw new ConfigurationException(
                'Source statuses must be a non-empty array'
            );
        }

        foreach ($sources as $source) {
            $id = self::orderStatus(
                $source,
                'source_statuses'
            );

            if ($id === $canceled || $id === $target) {
                throw new ConfigurationException(
                    'Invalid source status selection'
                );
            }
        }
    }
}
