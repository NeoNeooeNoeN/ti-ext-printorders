<?php

declare(strict_types=1);

namespace PrintOrders\NetworkPrinting;

class SettingsInput
{
    public static function boolean(
        mixed $value,
        string $name
    ): bool {
        return match ($value) {
            true, 1, '1' => true,
            false, 0, '0' => false,
            default => throw new ConfigurationException(
                'Invalid boolean input: '.$name
            ),
        };
    }

    public static function normalize(array $data): array
    {
        $enabled = self::boolean(
            $data['enabled'] ?? null,
            'enabled'
        );

        $autoStatus = self::boolean(
            $data['auto_status'] ?? null,
            'auto_status'
        );

        $notify = self::boolean(
            $data['notify_customer'] ?? null,
            'notify_customer'
        );

        $host = $data['host'] ?? '';

        if (!is_string($host)) {
            throw new ConfigurationException(
                'Invalid printer IPv4 address'
            );
        }

        $host = trim($host);

        if (($enabled || $host !== '')
            && !filter_var(
                $host,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_IPV4
            )) {
            throw new ConfigurationException(
                'Invalid printer IPv4 address'
            );
        }

        $port = Configuration::integer(
            $data['port'] ?? null,
            'port',
            1,
            65535
        );

        $name = $data['restaurant_name'] ?? null;

        if (!is_string($name)
            || trim($name) === ''
            || mb_strlen($name) > 80
            || preg_match('/[\x00-\x1F\x7F]/', $name)) {
            throw new ConfigurationException(
                'Invalid restaurant name'
            );
        }

        $delay = Configuration::integer(
            $data['status_delay_minutes'] ?? null,
            'status_delay_minutes',
            0,
            1440
        );

        $target = Configuration::orderStatus(
            $data['status'] ?? null,
            'status'
        );

        $canceled = Configuration::canceledStatus();

        if ($target === $canceled) {
            throw new ConfigurationException(
                'Target status must not be canceled status'
            );
        }

        $sources = $data['source_statuses'] ?? [];

        if (!is_array($sources) || $sources === []) {
            throw new ConfigurationException(
                'Source statuses must be a non-empty array'
            );
        }

        $normalizedSources = [];

        foreach ($sources as $source) {
            $id = Configuration::orderStatus(
                $source,
                'source_statuses'
            );

            if ($id === $target || $id === $canceled) {
                throw new ConfigurationException(
                    'Invalid source status selection'
                );
            }

            $normalizedSources[] = $id;
        }

        return [
            'enabled' => $enabled,
            'host' => $host,
            'port' => $port,
            'restaurant_name' => trim($name),
            'auto_status' => $autoStatus,
            'status' => $target,
            'status_delay_minutes' => $delay,
            'source_statuses' => array_values(
                array_unique($normalizedSources)
            ),
            'notify_customer' => $notify,
        ];
    }
}
