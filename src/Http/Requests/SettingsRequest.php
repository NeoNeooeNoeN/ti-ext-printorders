<?php

declare(strict_types=1);

namespace PrintOrders\NetworkPrinting\Http\Requests;

use Igniter\System\Classes\FormRequest;
use Illuminate\Validation\ValidationException;
use PrintOrders\NetworkPrinting\ConfigurationException;
use PrintOrders\NetworkPrinting\SettingsInput;

class SettingsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'host' => ['nullable', 'string'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'restaurant_name' => ['required', 'string', 'max:80'],
            'auto_status' => ['required', 'boolean'],
            'status' => ['required', 'integer'],
            'status_delay_minutes' => [
                'required', 'integer', 'between:0,1440',
            ],
            'source_statuses' => ['required', 'array', 'min:1'],
            'source_statuses.*' => ['required', 'integer'],
            'notify_customer' => ['required', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $raw = $this->input('Setting');

        if (!is_array($raw)) {
            throw ValidationException::withMessages([
                'settings' => 'Invalid settings form data.',
            ]);
        }

        // An empty input may have been converted to null
        // by Laravel's request middleware.
        if (array_key_exists('host', $raw)
            && $raw['host'] === null) {
            $raw['host'] = '';
        }

        try {
            $normalized = SettingsInput::normalize($raw);
        } catch (ConfigurationException $e) {
            throw ValidationException::withMessages([
                'settings' => $e->getMessage(),
            ]);
        }

        $this->merge($normalized);
    }
}
