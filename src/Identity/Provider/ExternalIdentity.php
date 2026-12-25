<?php

declare(strict_types=1);

namespace App\Identity\Provider;

use InvalidArgumentException;

final readonly class ExternalIdentity
{
    public function __construct(
        public string $providerIdentifier,
        public string $subject,
        public ?string $email = null,
        public bool $emailVerified = false,
        public ?string $displayName = null,
        public ?string $avatarUrl = null,
    ) {
        if (preg_match('/^[a-z][a-z0-9._-]{1,63}$/D', $providerIdentifier) !== 1) {
            throw new InvalidArgumentException('Identifiant de fournisseur externe invalide.');
        }

        if ($subject === '' || trim($subject) !== $subject || mb_strlen($subject) > 255) {
            throw new InvalidArgumentException('Identifiant sujet externe invalide.');
        }

        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Adresse e-mail externe invalide.');
        }

        if ($emailVerified && $email === null) {
            throw new InvalidArgumentException('Une adresse e-mail doit être présente pour être déclarée vérifiée.');
        }

        if ($displayName !== null && ($displayName === '' || mb_strlen($displayName) > 200)) {
            throw new InvalidArgumentException('Nom affiché externe invalide.');
        }

        if ($avatarUrl !== null) {
            $parts = parse_url($avatarUrl);
            if (
                filter_var($avatarUrl, FILTER_VALIDATE_URL) === false
                || !is_array($parts)
                || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
                || !isset($parts['host'])
            ) {
                throw new InvalidArgumentException('URL d’avatar externe invalide : HTTPS est obligatoire.');
            }
        }
    }
}
