<?php

declare(strict_types=1);

use App\Command\ProvisionAdministratorCommand;
use App\Command\SetupIdentityCommand;
use App\Identity\IdentityAccountStatus;
use App\Identity\IdentityAccountType;
use App\Identity\Provider\ExternalIdentity;
use App\Security\SecurityAuditLogger;
use App\Service\IdentityAccountStore;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

function assertIdentityDatabase(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$connection = DriverManager::getConnection([
    'driver' => 'pdo_sqlite',
    'memory' => true,
]);

$setup = new SetupIdentityCommand($connection);
assertIdentityDatabase(
    $setup->run(new ArrayInput([]), new BufferedOutput()) === Command::SUCCESS,
    'Identity schema setup must complete.',
);
assertIdentityDatabase(
    $setup->run(new ArrayInput([]), new BufferedOutput()) === Command::SUCCESS,
    'Identity schema setup must be idempotent.',
);

$store = new IdentityAccountStore($connection);

$passwordHasher = new Symfony\Component\PasswordHasher\Hasher\UserPasswordHasher(
    new Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactory([
        Symfony\Component\Security\Core\User\UserInterface::class => ['algorithm' => 'auto'],
    ])
);
$provision = new ProvisionAdministratorCommand($store, $connection, new SecurityAuditLogger($connection), $passwordHasher);
$provisionInput = new ArrayInput([
    '--email' => 'admin@example.test',
    '--google-sub' => 'google-admin-sub-001',
    '--display-name' => 'Test Administrator',
]);
assertIdentityDatabase(
    $provision->run($provisionInput, new BufferedOutput()) === Command::SUCCESS,
    'Administrator provisioning must complete.',
);
$provisioned = $store->findByProvider('google', 'google-admin-sub-001');
assertIdentityDatabase(
    ($provisioned['account_type'] ?? null) === IdentityAccountType::ADMINISTRATOR->value
        && ($provisioned['status'] ?? null) === IdentityAccountStatus::ACTIVE->value
        && (bool) ($provisioned['email_verified'] ?? false)
        && (bool) ($provisioned['provider_email_verified'] ?? false),
    'Administrator provisioning must create an active, verified, Google-linked account.',
);
assertIdentityDatabase(
    $provision->run($provisionInput, new BufferedOutput()) === Command::SUCCESS,
    'Administrator provisioning must be idempotent for the same verified subject.',
);

$firstAccount = $store->createAccount(
    IdentityAccountType::PERSONAL,
    IdentityAccountStatus::ACTIVE,
    'same@example.test',
    true,
    'First account',
);
$secondAccount = $store->createAccount(
    IdentityAccountType::PERSONAL,
    IdentityAccountStatus::ACTIVE,
    'same@example.test',
    true,
    'Second account',
);

assertIdentityDatabase($firstAccount !== $secondAccount, 'Internal account identifiers must be unique.');

$googleIdentity = new ExternalIdentity(
    'google',
    'google-subject-123',
    'same@example.test',
    true,
);
$githubIdentity = new ExternalIdentity(
    'github',
    'github-subject-456',
    'same@example.test',
    true,
);

$store->linkProvider($firstAccount, $googleIdentity);
$store->linkProvider($secondAccount, $githubIdentity);

$googleAccount = $store->findByProvider('google', 'google-subject-123');
$githubAccount = $store->findByProvider('github', 'github-subject-456');

assertIdentityDatabase(
    ($googleAccount['id'] ?? null) === $firstAccount,
    'Google subject must resolve to the explicitly linked account.',
);
assertIdentityDatabase(
    ($githubAccount['id'] ?? null) === $secondAccount,
    'GitHub subject must resolve to the explicitly linked account.',
);
assertIdentityDatabase(
    $googleAccount['id'] !== $githubAccount['id'],
    'Matching email addresses must never merge distinct accounts.',
);

$duplicateRejected = false;
try {
    $store->linkProvider($secondAccount, $googleIdentity);
} catch (UniqueConstraintViolationException) {
    $duplicateRejected = true;
}
assertIdentityDatabase($duplicateRejected, 'One external subject cannot be linked to two accounts.');

$missingAccountRejected = false;
try {
    $store->linkProvider(str_repeat('0', 32), new ExternalIdentity('meta', 'meta-subject-789'));
} catch (RuntimeException) {
    $missingAccountRejected = true;
}
assertIdentityDatabase($missingAccountRejected, 'Provider links require an existing provisioned account.');

$suspendedAccount = $store->createAccount(
    IdentityAccountType::PERSONAL,
    IdentityAccountStatus::SUSPENDED,
);
$suspendedIdentity = new ExternalIdentity('apple', 'apple-subject-999');
$store->linkProvider($suspendedAccount, $suspendedIdentity);
$suspendedResult = $store->findByProvider('apple', 'apple-subject-999');
assertIdentityDatabase(
    ($suspendedResult['status'] ?? null) === IdentityAccountStatus::SUSPENDED->value,
    'Account lifecycle state must remain visible to the authentication decision layer.',
);

echo "PASS: Identity DBAL schema, account isolation and provider-link constraints\n";
