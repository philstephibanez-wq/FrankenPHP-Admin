<?php

declare(strict_types=1);

namespace App\Identity;

enum IdentityAccountType: string
{
    case PERSONAL = 'PERSONAL';
    case ADMINISTRATOR = 'ADMINISTRATOR';
}
