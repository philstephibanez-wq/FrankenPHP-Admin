<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Platform\Filesystem\ApplicationPathResolver;
use App\Service\SiteRegistryService;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SiteRegistryServiceTest extends TestCase
{
    private string $directory;
    private string $path;
    private SiteRegistryService $registry;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/fpa-' . bin2hex(random_bytes(8));
        mkdir($this->directory, 0700, true);

        $this->path = $this->directory . '/sites.json';
        $this->registry = new SiteRegistryService(
            $this->path,
            new ApplicationPathResolver(dirname(__DIR__, 2))
        );

        $this->writeRegistry([
            'version' => 1,
            'sites' => [
                [
                    'id' => 'demo',
                    'name' => 'Demo',
                    'availability' => 'ON',
                    'maintenance_enabled' => false,
                    'protected' => false,
                    'custom_property' => 'preserved',
                    'state' => 'legacy-state',
                ],
                [
                    'id' => 'protected-site',
                    'availability' => 'ON',
                    'maintenance_enabled' => false,
                    'protected' => true,
                ],
            ],
        ]);
    }

    protected function tearDown(): void
    {
        foreach ([$this->path, $this->path . '.lock'] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    public function testListSites(): void
    {
        self::assertCount(2, $this->registry->listSites());
    }

    public function testGetSite(): void
    {
        self::assertSame('Demo', $this->registry->getSite('demo')['name']);
    }

    public function testUnknownSiteIsRejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Site inconnu');

        $this->registry->getSite('unknown');
    }

    public function testConfigurationIsPersistedAndOtherPropertiesArePreserved(): void
    {
        $site = $this->registry->setConfiguration('demo', 'OFF', true);

        self::assertSame('OFF', $site['availability']);
        self::assertTrue($site['maintenance_enabled']);
        self::assertSame('preserved', $site['custom_property']);
        self::assertArrayNotHasKey('state', $site);

        $reloaded = $this->registry->getSite('demo');
        self::assertSame('OFF', $reloaded['availability']);
    }

    public function testInvalidAvailabilityIsRejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Disponibilité non autorisée');

        $this->registry->setConfiguration('demo', 'UNKNOWN', false);
    }

    public function testProtectedSiteCannotBeDisabled(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('site protégé');

        $this->registry->setConfiguration('protected-site', 'OFF', false);
    }

    public function testProtectedSiteCannotEnterMaintenance(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('site protégé');

        $this->registry->setConfiguration('protected-site', 'ON', true);
    }

    public function testLegacyMaintenanceStateIsSupported(): void
    {
        $site = $this->registry->setState('demo', 'MAINTENANCE');

        self::assertSame('ON', $site['availability']);
        self::assertTrue($site['maintenance_enabled']);
    }

    public function testInvalidLegacyStateIsRejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Ancien état non autorisé');

        $this->registry->setState('demo', 'UNKNOWN');
    }

    public function testMissingRegistryIsRejected(): void
    {
        unlink($this->path);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Registre des sites inaccessible');

        $this->registry->listSites();
    }

    public function testInvalidJsonIsRejected(): void
    {
        file_put_contents($this->path, '{invalid');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Registre JSON invalide');

        $this->registry->listSites();
    }

    public function testInvalidRegistryStructureIsRejected(): void
    {
        $this->writeRegistry(['version' => 1]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Structure du registre invalide');

        $this->registry->listSites();
    }

    private function writeRegistry(array $data): void
    {
        file_put_contents(
            $this->path,
            json_encode($data, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)
        );
    }
}
