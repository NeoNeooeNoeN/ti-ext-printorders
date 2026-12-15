<?php

declare(strict_types=1);

use Igniter\Admin\Models\Status;
use PrintOrders\NetworkPrinting\Configuration;

return [
    'form' => [
        'toolbar' => [
            'buttons' => [
                'save' => [
                    'label' => 'lang:admin::lang.button_save',
                    'class' => 'btn btn-primary',
                    'data-request' => 'onSave',
                ],
            ],
        ],

        'fields' => [
            'enabled' => [
                'label' => 'Enable automatic printing',
                'type' => 'switch',
                'default' => Configuration::get('enabled', false),
                'comment' => 'Automatically print eligible pickup orders.',
            ],

            'restaurant_name' => [
                'label' => 'Restaurant name',
                'type' => 'text',
                'default' => Configuration::get(
                    'restaurant_name',
                    'RESTAURANT'
                ),
                'comment' => 'Name printed at the top of each receipt.',
            ],

            'host' => [
                'label' => 'Printer IPv4 address',
                'type' => 'text',
                'span' => 'left',
                'default' => Configuration::get('host', ''),
                'comment' => 'Use the address of a trusted network printer.',
            ],

            'port' => [
                'label' => 'TCP port',
                'type' => 'text',
                'span' => 'right',
                'default' => Configuration::get('port', 9100),
                'comment' => 'Default ESC/POS port: 9100.',
            ],

            'auto_status' => [
                'label' => 'Enable automatic order status update',
                'type' => 'switch',
                'default' => Configuration::get('auto_status', false),
            ],

            'status' => [
                'label' => 'Target order status',
                'type' => 'select',
                'options' => [
                    Status::class,
                    'getDropdownOptionsForOrder',
                ],
                'default' => Configuration::get('status', 3),
            ],

            'source_statuses' => [
                'label' => 'Source order statuses',
                'type' => 'checkboxlist',
                'options' => [
                    Status::class,
                    'getDropdownOptionsForOrder',
                ],
                'default' => Configuration::get(
                    'source_statuses',
                    [1, 2]
                ),
            ],

            'status_delay_minutes' => [
                'label' => 'Status update delay in minutes',
                'type' => 'text',
                'default' => Configuration::get(
                    'status_delay_minutes',
                    5
                ),
                'comment' => 'Delay after successful transmission.',
            ],

            'notify_customer' => [
                'label' => 'Notify customer',
                'type' => 'switch',
                'default' => Configuration::get(
                    'notify_customer',
                    false
                ),
            ],
        ],
    ],
];
