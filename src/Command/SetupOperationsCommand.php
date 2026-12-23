<?php

declare(strict_types=1);

namespace App\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:operations:setup', description: 'Initialise le suivi SQLite des opérations d’administration.')]
final class SetupOperationsCommand extends Command
{
    public function __construct(private readonly Connection $connection)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $this->connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS admin_site_operations (
                id VARCHAR(32) NOT NULL PRIMARY KEY,
                site_id VARCHAR(64) NOT NULL,
                previous_state VARCHAR(100) NOT NULL,
                requested_state VARCHAR(100) NOT NULL,
                status VARCHAR(16) NOT NULL CHECK (status IN ('PENDING', 'RUNNING', 'SUCCESS', 'FAILED')),
                created_at VARCHAR(40) NOT NULL,
                started_at VARCHAR(40) DEFAULT NULL,
                finished_at VARCHAR(40) DEFAULT NULL,
                error_message TEXT DEFAULT NULL,
                previous_availability VARCHAR(3) DEFAULT NULL,
                requested_availability VARCHAR(3) DEFAULT NULL,
                previous_maintenance_enabled INTEGER DEFAULT NULL,
                requested_maintenance_enabled INTEGER DEFAULT NULL
            )
            SQL);

        $columns = array_column($this->connection->fetchAllAssociative('PRAGMA table_info(admin_site_operations)'), 'name');
        $required = [
            'previous_availability' => 'VARCHAR(3) DEFAULT NULL',
            'requested_availability' => 'VARCHAR(3) DEFAULT NULL',
            'previous_maintenance_enabled' => 'INTEGER DEFAULT NULL',
            'requested_maintenance_enabled' => 'INTEGER DEFAULT NULL',
        ];
        foreach ($required as $name => $definition) {
            if (!in_array($name, $columns, true)) {
                $this->connection->executeStatement(sprintf('ALTER TABLE admin_site_operations ADD COLUMN %s %s', $name, $definition));
            }
        }
        $this->connection->executeStatement(
            'CREATE INDEX IF NOT EXISTS idx_admin_site_operations_created ON admin_site_operations (created_at DESC)',
        );
        $this->connection->executeStatement(<<<'SQL'
            CREATE UNIQUE INDEX IF NOT EXISTS uniq_admin_site_active_operation
            ON admin_site_operations (site_id)
            WHERE status IN ('PENDING', 'RUNNING')
            SQL);
        $io->success('Schéma des opérations migré : disponibilité et maintenance indépendantes.');
        return Command::SUCCESS;
    }
}
