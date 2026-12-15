<?php

declare(strict_types=1);

namespace PrintOrders\NetworkPrinting\Models;

use Igniter\Flame\Database\Model;
use PrintOrders\NetworkPrinting\Actions\ValidatedSettingsModel;

/**
 * Persistent PrintOrders settings.
 *
 * @method static mixed get(string $key, mixed $default = null)
 * @method static bool set(string|array $key, mixed $value = null)
 * @mixin ValidatedSettingsModel
 */
class Settings extends Model
{
    public array $implement = [ValidatedSettingsModel::class];

    public string $settingsCode = 'printorders_networkprinting_settings';

    public string $settingsFieldsConfig = 'settings';
}
