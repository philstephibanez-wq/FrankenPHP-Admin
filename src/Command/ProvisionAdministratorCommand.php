<?php

declare(strict_types=1);

namespace App\Command;

use App\Identity\IdentityAccountStatus;
use App\Identity\IdentityAccountType;
use App\Identity\Provider\ExternalIdentity;
use App\Security\AdministratorUser;
use App\Security\SecurityAuditLogger;
use App\Service\IdentityAccountStore;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:identity:provision-administrator',
    description: 'Provisionne explicitement un compte administrateur (lié à un sujet Google et/ou avec mot de passe).',
)]
final class ProvisionAdministratorCommand extends Command
{
    public function __construct(
        private readonly IdentityAccountStore $accounts,
        private readonly Connection $connection,
        private readonly SecurityAuditLogger $audit,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('email', null, InputOption::VALUE_REQUIRED, 'Adresse e-mail vérifiée de l’administrateur.')
            ->addOption('google-sub', null, InputOption::VALUE_OPTIONAL, 'Claim sub immuable fourni par Google (facultatif si --password est utilisé).')
            ->addOption('display-name', null, InputOption::VALUE_OPTIONAL, 'Nom affiché de l’administrateur.')
            ->addOption('password', null, InputOption::VALUE_REQUIRED, 'Mot de passe initial du compte (hashé, jamais stocké en clair).');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = trim((string) $input->getOption('email'));
        $subject = trim((string) ($input->getOption('google-sub') ?? ''));
        $password = $input->getOption('password');
        $password = is_string($password) && $password !== '' ? $password : null;
        $displayName = $input->getOption('display-name');
        $displayName = is_string($displayName) && trim($displayName) !== '' ? trim($displayName) : null;

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254) {
            throw new InvalidArgumentException('Une adresse e-mail valide est obligatoire.');
        }
        if ($subject === '' && $password === null) {
            throw new InvalidArgumentException('Indiquez --google-sub et/ou --password.');
        }
        if ($subject !== '' && strlen($subject) > 255) {
            throw new InvalidArgumentException('Un Google sub non vide de 255 caractères maximum est obligatoire.');
        }
        if ($password !== null && strlen($password) < 12) {
            throw new InvalidArgumentException('Le mot de passe doit contenir au moins 10 caractères.');
        }

        $existing = $subject !== '' ? $this->accounts->findByProvider('google', $subject) : null;
        $existingByEmail = $this->accounts->findAccountByEmail($email);
        if ($existingByEmail !== null) {
            $existing = $existingByEmail;
        }

        if ($existing !== null) {
            if (($existing['account_type'] ?? null) !== IdentityAccountType::ADMINISTRATOR->value
                || ($existing['status'] ?? null) !== IdentityAccountStatus::ACTIVE->value
                || ($existing['email'] ?? null) !== $email
            ) {
                throw new InvalidArgumentException('Ce compte est déjà lié à un autre profil ou non autorisé.');
            }
            if ($password !== null) {
                $this->accounts->setPasswordHash(
                    (string) $existing['id'],
                    $this->passwordHasher->hashPassword(new AdministratorUser((string) $existing['id'], $email, null, ''), $password),
                );
                $this->audit->record(null, 'admin.identity.password_set', [
                    'target_account_id' => $existing['id'],
                    'result' => 'success',
                ]);
                $io->success(sprintf('Mot de passe défini pour le compte administrateur %s.', $existing['id']));
            } else {
                $io->success(sprintf('Le compte administrateur %s est déjà provisionné.', $existing['id']));
            }

            return Command::SUCCESS;
        }

        $this->connection->beginTransaction();
        try {
            $accountId = $this->accounts->createAccount(
                IdentityAccountType::ADMINISTRATOR,
                IdentityAccountStatus::ACTIVE,
                $email,
                true,
                $displayName,
            );
            if ($subject !== '') {
                $this->accounts->linkProvider($accountId, new ExternalIdentity('google', $subject, $email, true));
            }
            if ($password !== null) {
                $this->accounts->setPasswordHash(
                    $accountId,
                    $this->passwordHasher->hashPassword(new AdministratorUser($accountId, $email, $displayName, ''), $password),
                );
            }
            $this->audit->record(null, 'admin.identity.provisioned', [
                'provider' => $subject !== '' ? 'google' : null,
                'password_set' => $password !== null,
                'target_account_id' => $accountId,
                'result' => 'success',
            ]);
            $this->connection->commit();
        } catch (\Throwable $exception) {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
            throw $exception;
        }

        $io->success(sprintf('Compte administrateur créé : %s', $accountId));
        $io->note('La connexion reste soumise à l’enrôlement MFA TOTP.');

        return Command::SUCCESS;
    }
}
