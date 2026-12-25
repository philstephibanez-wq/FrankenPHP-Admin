<?php

declare(strict_types=1);

namespace App\Identity;

enum IdentityAccountStatus: string
{
    case PENDING = 'PENDING';
    case ACTIVE = 'ACTIVE';
    case SUSPENDED = 'SUSPENDED';
    case DISABLED = 'DISABLED';
    case DELETED = 'DELETED';
}
