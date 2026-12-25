<?php

declare(strict_types=1);

namespace App\Identity\Provider;

enum TokenEndpointAuthenticationMethod: string
{
    case CLIENT_SECRET_BASIC = 'client_secret_basic';
    case CLIENT_SECRET_POST = 'client_secret_post';
}
