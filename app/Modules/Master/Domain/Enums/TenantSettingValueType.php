<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\Enums;

enum TenantSettingValueType: string
{
    case STRING = 'string';
    case TEXT = 'text';
    case INTEGER = 'integer';
    case FLOAT = 'float';
    case BOOLEAN = 'boolean';
    case ENUM = 'enum';
    case SECRET = 'secret';
    case EMAIL = 'email';
    case URL = 'url';
    case COLOR = 'color';
}
