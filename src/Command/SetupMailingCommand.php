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

#[AsCommand(name: 'app:mailing:setup', description: 'Initialise les tables de messagerie transactionnelle.') ]
final class SetupMailingCommand extends Command
{
    public function __construct(private readonly Connection $connection)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $schema = $this->connection->createSchemaManager();

        if (!$schema->tablesExist(['admin_mail_deliveries'])) {
            $table = new Table('admin_mail_deliveries');
            $table->addColumn('id', 'string', ['length' => 32]);
            $table->addColumn('recipient', 'string', ['length' => 254]);
            $table->addColumn('subject', 'string', ['length' => 200]);
            $table->addColumn('template', 'string', ['length' => 100]);
            $table->addColumn('purpose', 'string', ['length' => 32]);
            $table->addColumn('status', 'string', ['length' => 16]);
            $table->addColumn('attempt_count', 'integer', ['default' => 0]);
            $table->addColumn('created_at', 'string', ['length' => 40]);
            $table->addColumn('updated_at', 'string', ['length' => 40]);
            $table->addColumn('sent_at', 'string', ['length' => 40, 'notnull' => false]);
            $table->addColumn('last_error', 'text', ['notnull' => false]);
            $table->setPrimaryKey(['id']);
            $table->addIndex(['status', 'created_at'], 'idx_admin_mail_status_created');
            $schema->createTable($table);
        }

        if (!$schema->tablesExist(['admin_email_verifications'])) {
            $table = new Table('admin_email_verifications');
            $table->addColumn('id', 'string', ['length' => 32]);
            $table->addColumn('subject_id', 'string', ['length' => 128]);
            $table->addColumn('email', 'string', ['length' => 254]);
            $table->addColumn('token_hash', 'string', ['length' => 64]);
            $table->addColumn('created_at', 'string', ['length' => 40]);
            $table->addColumn('expires_at', 'string', ['length' => 40]);
            $table->addColumn('verified_at', 'string', ['length' => 40, 'notnull' => false]);
            $table->setPrimaryKey(['id']);
            $table->addUniqueIndex(['token_hash'], 'uniq_admin_email_verification_token');
            $table->addIndex(['subject_id', 'email'], 'idx_admin_email_verification_subject');
            $schema->createTable($table);
        }

        (new SymfonyStyle($input, $output))->success(
            'Tables de messagerie et de vérification d’adresse initialisées.',
        );

        return Command::SUCCESS;
    }
}
