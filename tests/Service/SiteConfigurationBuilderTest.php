<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\SiteConfigurationBuilder;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SiteConfigurationBuilderTest extends TestCase
{
    private SiteConfigurationBuilder $builder;
    private string $root;

    protected function setUp(): void
    {
        $this->builder = new SiteConfigurationBuilder();
        $this->root = sys_get_temp_dir() . '/fpa-builder-' . bin2hex(random_bytes(8));
        mkdir($this->root, 0700, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->root)) {
            rmdir($this->root);
        }
    }

    private function site(array $overrides = []): array
    {
        return array_replace([
            'id' => 'demo',
            'name' => 'Demo',
            'host' => 'demo.local',
            'port' => 80,
            'root' => $this->root,
            'availability' => 'ON',
            'maintenance_enabled' => false,
            'protected' => false,
            'scheme' => 'http',
            'bind' => '127.0.0.1',
        ], $overrides);
    }

    public function testBuildsActiveSiteConfiguration(): void
    {
        $configuration = $this->builder->build([$this->site()]);

        self::assertStringContainsString('demo.local {', $configuration);
        self::assertStringContainsString('root * "' . $this->root . '"', $configuration);
        self::assertStringContainsString('php_server', $configuration);
    }

    public function testBuildsMaintenanceConfiguration(): void
    {
        $configuration = $this->builder->build([
            $this->site(['maintenance_enabled' => true]),
        ]);

        self::assertStringContainsString('error 503', $configuration);
        self::assertStringContainsString('/maintenance.html', $configuration);
    }

    public function testBuildsUnavailableConfiguration(): void
    {
        $configuration = $this->builder->build([
            $this->site(['availability' => 'OFF']),
        ]);

        self::assertStringContainsString('error 404', $configuration);
        self::assertStringContainsString('/off.html', $configuration);
    }

    public function testRejectsEmptySiteList(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Aucun site déclaré');

        $this->builder->build([]);
    }

    public function testRejectsDuplicateSiteIdentifiers(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Identifiant de site dupliqué');

        $this->builder->build([
            $this->site(),
            $this->site(['host' => 'other.local', 'port' => 8080]),
        ]);
    }

    public function testRejectsDuplicateListeningEndpoints(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Adresse d'écoute dupliquée");

        $this->builder->build([
            $this->site(['id' => 'first']),
            $this->site(['id' => 'second']),
        ]);
    }

    public function testRejectsInvalidPort(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Port invalide');

        $this->builder->build([
            $this->site(['port' => 70000]),
        ]);
    }

    public function testRejectsProtectedSiteInMaintenance(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('site protégé');

        $this->builder->build([
            $this->site([
                'protected' => true,
                'maintenance_enabled' => true,
            ]),
        ]);
    }
}
