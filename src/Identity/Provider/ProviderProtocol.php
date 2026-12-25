<?php

declare(strict_types=1);

namespace App\Identity\Provider;

enum ProviderProtocol: string
{
    case OPENID_CONNECT = 'oidc';
    case OAUTH_2 = 'oauth2';
}
