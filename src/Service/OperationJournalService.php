<?php

declare(strict_types=1);

namespace App\Service;

use App\Platform\Filesystem\ApplicationPathResolver;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class OperationJournalService
{
    private readonly string $deployPath;

    public function __construct(
        #[Autowire('%env(CADDY_DEPLOY_PATH)%')]
        string $deployPath,
        ApplicationPathResolver $pathResolver,
    ) {
        $this->deployPath = $pathResolver->resolve($deployPath);
    }

    public function getRecent(int $limit = 20): array
    {
        $path = rtrim($this->deployPath, '/\\') . DIRECTORY_SEPARATOR . 'operations.jsonl';

        if (!is_file($path) || !is_readable($path)) {
            return [];
        }

        $lines = file(
            $path,
            FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES
        );

        if ($lines === false) {
            return [];
        }

        $entries = [];

        foreach (array_slice($lines, -max(1, min($limit, 100))) as $line) {
            try {
                $entry = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                continue;
            }

            if (is_array($entry)) {
                $entries[] = $entry;
            }
        }

        return array_reverse($entries);
    }
}
