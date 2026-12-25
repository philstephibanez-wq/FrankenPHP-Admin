<?php

declare(strict_types=1);

namespace App\Command;

use App\Identity\IdentityAccountStatus;
use App\Identity\IdentityAccountType;
use App\Identity\Provider\ExternalIdentity;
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

#[AsCommand(
    name: 'app:identity:provision-administrator',
    description: 'Provisionne explicitement un compte administrateur lié à un sujet Google.',
)]
final class ProvisionAdministratorCommand extends Command
{
    public function __construct(
        private readonly IdentityAccountStore $accounts,
        private readonly Connection $connection,
        private readonly SecurityAuditLogger $audit,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('email', null, InputOption::VALUE_REQUIRED, 'Adresse e-mail vérifiée de l’administrateur.')
            ->addOption('google-sub', null, InputOption::VALUE_REQUIRED, 'Claim sub immuable fourni par Google.')
            ->addOption('display-name', null, InputOption::VALUE_OPTIONAL, 'Nom affiché de l’administrateur.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = trim((string) $input->getOption('email'));
        $subject = trim((string) $input->getOption('google-sub'));
        $displayName = $input->getOption('display-name');
        $displayName = is_string($displayName) && trim($displayName) !== '' ? trim($displayName) : null;

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254) {
            throw new InvalidArgumentException('Une adresse e-mail valide est obligatoire.');
        }
        if ($subject === '' || strlen($subject) > 255) {
            throw new InvalidArgumentException('Un Google sub non vide de 255 caractères maximum est obligatoire.');
        }

        $existing = $this->accounts->findByProvider('google', $subject);
        if ($existing !== null) {
            if (($existing['account_type'] ?? null) !== IdentityAccountType::ADMINISTRATOR->value
                || ($existing['status'] ?? null) !== IdentityAccountStatus::ACTIVE->value
                || ($existing['email'] ?? null) !== $email
            ) {
                throw new InvalidArgumentException('Ce sujet Google est déjà lié à un compte différent ou non autorisé.');
            }

            $io->success(sprintf('Le compte administrateur %s est déjà provisionné.', $existing['id']));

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
            $this->accounts->linkProvider($accountId, new ExternalIdentity('google', $subject, $email, true));
            $this->audit->record(null, 'admin.identity.provisioned', [
                'provider' => 'google',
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
        $io->note('La connexion reste soumise à la validation Google et à l’enrôlement MFA TOTP.');

        return Command::SUCCESS;
    }
}
