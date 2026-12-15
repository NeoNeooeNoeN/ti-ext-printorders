<?php

declare(strict_types=1);

namespace PrintOrders\NetworkPrinting\Actions;

use Igniter\System\Actions\SettingsModel;
use Illuminate\Validation\ValidationException;
use PrintOrders\NetworkPrinting\ConfigurationException;
use PrintOrders\NetworkPrinting\SettingsInput;

class ValidatedSettingsModel extends SettingsModel
{
    public function set(
        string|array $key,
        mixed $value = null
    ): bool {
        $changes = is_array($key)
            ? $key
            : [$key => $value];

        $defaults = [
            'enabled' => false,
            'host' => '',
            'port' => 9100,
            'restaurant_name' => 'RESTAURANT',
            'auto_status' => false,
            'status' => 3,
            'status_delay_minutes' => 5,
            'source_statuses' => [1, 2],
            'notify_customer' => false,
        ];

        foreach ($defaults as $name => $default) {
            $defaults[$name] = config(
                'printorders.'.$name,
                $default
            );
        }

        $current = [];

        foreach ($defaults as $name => $default) {
            $current[$name] = $this->get(
                $name,
                $default
            );
        }

        $data = array_replace($current, $changes);

        try {
            $normalized = SettingsInput::normalize($data);
        } catch (ConfigurationException $e) {
            throw ValidationException::withMessages([
                'settings' => $e->getMessage(),
            ]);
        }

        return parent::set($normalized);
    }
}
