<?php

declare(strict_types=1);

namespace App\Service;

use InvalidArgumentException;

final class MailTemplateCatalog
{
    private const TEMPLATES = [
        'email_verification' => 'emails/email_verification',
        'security_notification' => 'emails/security_notification',
        'operation_failed' => 'emails/operation_failed',
    ];

    public static function resolve(string $name): string
    {
        if (!isset(self::TEMPLATES[$name])) {
            throw new InvalidArgumentException('Modèle de courriel non autorisé.');
        }

        return self::TEMPLATES[$name];
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::TEMPLATES);
    }
}
