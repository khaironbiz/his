<?php

declare(strict_types=1);

namespace App\Modules\IAM\Domain\Enums;

enum AuthEventType: string
{
    case LOGIN_SUCCESS = 'auth.login.success';
    case LOGIN_FAILED = 'auth.login.failed';
    case ACCOUNT_LOCKED = 'auth.account.locked';
    case LOGOUT = 'auth.logout';
    case IDLE_TIMEOUT = 'auth.session.idle_timeout';
    case TOTP_CONFIRMED = 'auth.totp.confirmed';
    case TOTP_RESET = 'auth.totp.reset';
    case USER_CREATED = 'iam.user.created';
    case USER_UPDATED = 'iam.user.updated';
    case USER_ROLES_SYNCED = 'iam.user_roles.synced';
    case USER_STATUS_CHANGED = 'iam.user.status_changed';
    case USER_PIN_RESET = 'iam.user.pin_reset';
    case USER_UNLOCKED = 'iam.user.unlocked';
    case TENANT_SWITCHED = 'auth.tenant.switched';
}
