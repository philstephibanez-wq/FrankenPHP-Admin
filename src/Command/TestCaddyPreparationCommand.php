<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\CaddyConfigurationManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:test-caddy-preparation',
    description: 'Teste la préparation des configurations Caddy sans application.'
)]
final class TestCaddyPreparationCommand extends Command
{
    public function __construct(
        private readonly CaddyConfigurationManager $manager,
    ) {
        parent::__construct();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        foreach (['ON', 'OFF', 'MAINTENANCE'] as $state) {
            $result = $this->manager->prepare('demo', $state);

            $output->writeln(sprintf(
                '<info>%s : VALIDÉ</info> — %s',
                $state,
                $result['candidate'],
            ));
        }

        return Command::SUCCESS;
    }
}
