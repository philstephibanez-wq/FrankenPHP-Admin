<?php

declare(strict_types=1);

namespace App\Command;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Table;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:identity:setup',
    description: 'Initialise les tables du cœur d’identité et des liaisons fournisseurs.',
)]
final class SetupIdentityCommand extends Command
{
    public function __construct(private readonly Connection $connection)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $schema = $this->connection->createSchemaManager();

        if ($schema->tablesExist(['fpa_identity_accounts'])
            && !isset($schema->listTableColumns('fpa_identity_accounts')['password_hash'])
        ) {
            $this->connection->executeStatement('ALTER TABLE fpa_identity_accounts ADD password_hash VARCHAR(255) DEFAULT NULL');
        }

        if ($schema->tablesExist(['fpa_identity_accounts'])
            && !isset($schema->listTableColumns('fpa_identity_accounts')['roles'])
        ) {
            $this->connection->executeStatement("ALTER TABLE fpa_identity_accounts ADD roles VARCHAR(255) NOT NULL DEFAULT '[\"ROLE_ADMIN\"]'");
        }

        if ($schema->tablesExist(['fpa_identity_accounts'])
            && !isset($schema->listTableColumns('fpa_identity_accounts')['username'])
        ) {
            $this->connection->executeStatement('ALTER TABLE fpa_identity_accounts ADD username VARCHAR(64) DEFAULT NULL');
            $this->connection->executeStatement('CREATE UNIQUE INDEX IF NOT EXISTS uniq_fpa_identity_accounts_username ON fpa_identity_accounts (username)');
        }

        if (!$schema->tablesExist(['fpa_identity_accounts'])) {
            $accounts = new Table('fpa_identity_accounts');
            $accounts->addColumn('id', 'string', ['length' => 32]);
            $accounts->addColumn('account_type', 'string', ['length' => 24]);
            $accounts->addColumn('status', 'string', ['length' => 16]);
            $accounts->addColumn('email', 'string', ['length' => 254, 'notnull' => false]);
            $accounts->addColumn('email_verified', 'boolean', ['default' => false]);
            $accounts->addColumn('display_name', 'string', ['length' => 200, 'notnull' => false]);
            $accounts->addColumn('username', 'string', ['length' => 64, 'notnull' => false]);
            $accounts->addColumn('password_hash', 'string', ['length' => 255, 'notnull' => false]);
            $accounts->addColumn('roles', 'string', ['length' => 255, 'default' => '["ROLE_ADMIN"]']);
            $accounts->addColumn('created_at', 'string', ['length' => 40]);
            $accounts->addColumn('updated_at', 'string', ['length' => 40]);
            $accounts->setPrimaryKey(['id']);
            $accounts->addIndex(['account_type', 'status'], 'idx_fpa_identity_type_status');
            $accounts->addUniqueIndex(['username'], 'uniq_fpa_identity_accounts_username');
            $schema->createTable($accounts);
        }

        if (!$schema->tablesExist(['fpa_email_codes'])) {
            $codes = new Table('fpa_email_codes');
            $codes->addColumn('id', 'string', ['length' => 32]);
            $codes->addColumn('purpose', 'string', ['length' => 32]);
            $codes->addColumn('subject_id', 'string', ['length' => 32, 'notnull' => false]);
            $codes->addColumn('email', 'string', ['length' => 254]);
            $codes->addColumn('code_hash', 'string', ['length' => 255]);
            $codes->addColumn('expires_at', 'string', ['length' => 40]);
            $codes->addColumn('used_at', 'string', ['length' => 40, 'notnull' => false]);
            $codes->addColumn('created_at', 'string', ['length' => 40]);
            $codes->setPrimaryKey(['id']);
            $codes->addIndex(['purpose', 'subject_id'], 'idx_fpa_email_codes_subject');
            $codes->addIndex(['purpose', 'email'], 'idx_fpa_email_codes_email');
            $schema->createTable($codes);
        }

        if (!$schema->tablesExist(['fpa_identity_provider_links'])) {
            $links = new Table('fpa_identity_provider_links');
            $links->addColumn('id', 'string', ['length' => 32]);
            $links->addColumn('account_id', 'string', ['length' => 32]);
            $links->addColumn('provider_identifier', 'string', ['length' => 64]);
            $links->addColumn('provider_subject', 'string', ['length' => 255]);
            $links->addColumn('provider_email', 'string', ['length' => 254, 'notnull' => false]);
            $links->addColumn('provider_email_verified', 'boolean', ['default' => false]);
            $links->addColumn('linked_at', 'string', ['length' => 40]);
            $links->setPrimaryKey(['id']);
            $links->addUniqueIndex(
                ['provider_identifier', 'provider_subject'],
                'uniq_fpa_identity_provider_subject',
            );
            $links->addIndex(['account_id'], 'idx_fpa_identity_provider_account');
            $links->addForeignKeyConstraint(
                'fpa_identity_accounts',
                ['account_id'],
                ['id'],
                ['onDelete' => 'CASCADE'],
                'fk_fpa_identity_provider_account',
            );
            $schema->createTable($links);
        }

        if (!$schema->tablesExist(['fpa_admin_mfa_factors'])) {
            $factors = new Table('fpa_admin_mfa_factors');
            $factors->addColumn('account_id', 'string', ['length' => 32]);
            $factors->addColumn('secret_ciphertext', 'text');
            $factors->addColumn('enabled_at', 'string', ['length' => 40, 'notnull' => false]);
            $factors->addColumn('last_accepted_step', 'bigint', ['notnull' => false]);
            $factors->addColumn('created_at', 'string', ['length' => 40]);
            $factors->addColumn('updated_at', 'string', ['length' => 40]);
            $factors->setPrimaryKey(['account_id']);
            $factors->addForeignKeyConstraint(
                'fpa_identity_accounts',
                ['account_id'],
                ['id'],
                ['onDelete' => 'CASCADE'],
                'fk_fpa_admin_mfa_account',
            );
            $schema->createTable($factors);
        }

        if (!$schema->tablesExist(['fpa_admin_mfa_recovery_codes'])) {
            $recoveryCodes = new Table('fpa_admin_mfa_recovery_codes');
            $recoveryCodes->addColumn('id', 'string', ['length' => 32]);
            $recoveryCodes->addColumn('account_id', 'string', ['length' => 32]);
            $recoveryCodes->addColumn('code_hash', 'string', ['length' => 255]);
            $recoveryCodes->addColumn('created_at', 'string', ['length' => 40]);
            $recoveryCodes->addColumn('used_at', 'string', ['length' => 40, 'notnull' => false]);
            $recoveryCodes->setPrimaryKey(['id']);
            $recoveryCodes->addUniqueIndex(['account_id', 'code_hash'], 'uniq_fpa_admin_recovery_hash');
            $recoveryCodes->addIndex(['account_id', 'used_at'], 'idx_fpa_admin_recovery_account_used');
            $recoveryCodes->addForeignKeyConstraint(
                'fpa_identity_accounts',
                ['account_id'],
                ['id'],
                ['onDelete' => 'CASCADE'],
                'fk_fpa_admin_recovery_account',
            );
            $schema->createTable($recoveryCodes);
        }

        if (!$schema->tablesExist(['fpa_security_audit_events'])) {
            $events = new Table('fpa_security_audit_events');
            $events->addColumn('id', 'string', ['length' => 32]);
            $events->addColumn('actor_account_id', 'string', ['length' => 32, 'notnull' => false]);
            $events->addColumn('event_type', 'string', ['length' => 80]);
            $events->addColumn('occurred_at', 'string', ['length' => 40]);
            $events->addColumn('details_json', 'text');
            $events->setPrimaryKey(['id']);
            $events->addIndex(['event_type', 'occurred_at'], 'idx_fpa_security_audit_type_date');
            $events->addIndex(['actor_account_id', 'occurred_at'], 'idx_fpa_security_audit_actor_date');
            $events->addForeignKeyConstraint(
                'fpa_identity_accounts',
                ['actor_account_id'],
                ['id'],
                ['onDelete' => 'SET NULL'],
                'fk_fpa_security_audit_actor',
            );
            $schema->createTable($events);
        }

        if (!$schema->tablesExist(['fpa_security_rate_limits'])) {
            $limits = new Table('fpa_security_rate_limits');
            $limits->addColumn('bucket_key', 'string', ['length' => 64]);
            $limits->addColumn('scope', 'string', ['length' => 80]);
            $limits->addColumn('subject_hash', 'string', ['length' => 64]);
            $limits->addColumn('window_started_at', 'integer');
            $limits->addColumn('attempt_count', 'integer', ['default' => 0]);
            $limits->addColumn('blocked_until', 'integer', ['notnull' => false]);
            $limits->addColumn('updated_at', 'string', ['length' => 40]);
            $limits->setPrimaryKey(['bucket_key']);
            $limits->addIndex(['scope', 'updated_at'], 'idx_fpa_security_rate_scope_date');
            $schema->createTable($limits);
        }

        if (!$schema->tablesExist(['fpa_api_tokens'])) {
            $tokens = new Table('fpa_api_tokens');
            $tokens->addColumn('id', 'string', ['length' => 32]);
            $tokens->addColumn('name', 'string', ['length' => 100]);
            $tokens->addColumn('token_hash', 'string', ['length' => 64]);
            $tokens->addColumn('account_id', 'string', ['length' => 32]);
            $tokens->addColumn('created_at', 'string', ['length' => 40]);
            $tokens->addColumn('revoked_at', 'string', ['length' => 40, 'notnull' => false]);
            $tokens->addColumn('last_used_at', 'string', ['length' => 40, 'notnull' => false]);
            $tokens->setPrimaryKey(['id']);
            $tokens->addUniqueIndex(['token_hash'], 'uniq_fpa_api_token_hash');
            $tokens->addIndex(['account_id'], 'idx_fpa_api_tokens_account');
            $schema->createTable($tokens);
        }

        (new SymfonyStyle($input, $output))->success(
            'Tables Identity Core, MFA, audit et limitation de débit initialisées.',
        );

        return Command::SUCCESS;
    }
}
