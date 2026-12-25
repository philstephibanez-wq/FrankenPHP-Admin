<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\SiteModelV2ToV3Mapper;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use stdClass;

final class SiteModelV2ToV3MapperTest extends TestCase
{
    public function testMapsMonoDocumentAndDoesNotMutateInput(): void
    {
        $input = $this->monoDocument();
        $result = (new SiteModelV2ToV3Mapper())->map($input, true, ['main' => '/srv/demo/public']);

        self::assertSame(2, $input->schema_version);
        self::assertSame('MONO', $input->site->mode);
        self::assertSame(3, $result->schema_version);
        self::assertFalse(property_exists($result->site, 'mode'));
        self::assertFalse(property_exists($result, 'components'));
        self::assertSame('runtime', $result->virtual_hosts[0]->target->type);
        self::assertSame('frankenphp-admin-maintenance-v1', $result->maintenance->contract);
        self::assertSame('/.well-known/frankenphp-admin/maintenance', $result->maintenance->endpoint);
        self::assertFalse(property_exists($result->maintenance, 'adapter'));
    }

    public function testMapsComponentTargetWhenItReferencesExactlyOneRuntime(): void
    {
        $input = $this->monoDocument();
        $input->site->mode = 'MULTI';
        $input->components = [(object) [
            'id' => 'frontend',
            'runtime_targets' => ['app-runtime'],
        ]];
        $input->virtual_hosts[0]->target = (object) ['type' => 'component', 'id' => 'frontend'];

        $result = (new SiteModelV2ToV3Mapper())->map($input, true, ['main' => '/srv/demo/public']);

        self::assertSame('runtime', $result->virtual_hosts[0]->target->type);
        self::assertSame('app-runtime', $result->virtual_hosts[0]->target->id);
        self::assertSame('component', $input->virtual_hosts[0]->target->type);
    }

    public function testRejectsComponentWithSeveralRuntimesAsAmbiguous(): void
    {
        $input = $this->monoDocument();
        $input->components = [(object) [
            'id' => 'frontend',
            'runtime_targets' => ['app-runtime', 'worker-runtime'],
        ]];
        $input->virtual_hosts[0]->target = (object) ['type' => 'component', 'id' => 'frontend'];

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('exactement un runtime');

        (new SiteModelV2ToV3Mapper())->map($input, true, ['main' => '/srv/demo/public']);
    }

    public function testRejectsComponentWithoutRuntime(): void
    {
        $input = $this->monoDocument();
        $input->components = [(object) ['id' => 'frontend', 'runtime_targets' => []]];
        $input->virtual_hosts[0]->target = (object) ['type' => 'component', 'id' => 'frontend'];

        $this->expectException(InvalidArgumentException::class);
        (new SiteModelV2ToV3Mapper())->map($input, true, ['main' => '/srv/demo/public']);
    }

    public function testRejectsUnknownComponentTarget(): void
    {
        $input = $this->monoDocument();
        $input->virtual_hosts[0]->target = (object) ['type' => 'component', 'id' => 'missing'];

        $this->expectException(InvalidArgumentException::class);
        (new SiteModelV2ToV3Mapper())->map($input, true, ['main' => '/srv/demo/public']);
    }

    public function testMapsExplicitDocumentRoot(): void
    {
        $input = $this->monoDocument();
        $result = (new SiteModelV2ToV3Mapper())->map($input, true, ['main' => '/srv/demo/public']);

        self::assertSame('/srv/demo/public', $result->virtual_hosts[0]->document_root);
        self::assertFalse(property_exists($input->virtual_hosts[0], 'document_root'));
    }

    public function testRequiresExplicitDocumentRootMapping(): void
    {
        $input = $this->monoDocument();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('document_root doit être fourni explicitement');

        (new SiteModelV2ToV3Mapper())->map($input, true);
    }

    public function testRequiresExplicitMaintenanceMigrationConfirmation(): void
    {
        $input = $this->monoDocument();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Migration de maintenance V2 non confirmée');

        (new SiteModelV2ToV3Mapper())->map($input);
    }

    public function testRejectsNonV2Input(): void
    {
        $input = $this->monoDocument();
        $input->schema_version = 3;

        $this->expectException(InvalidArgumentException::class);
        (new SiteModelV2ToV3Mapper())->map($input);
    }

    private function monoDocument(): stdClass
    {
        return json_decode(<<<'JSON'
        {
          "schema_version": 2,
          "site": {"id": "demo", "name": "Demo", "mode": "MONO", "protected": false},
          "virtual_hosts": [{
            "id": "main",
            "hostnames": ["demo.local"],
            "scheme": "http",
            "bind": "127.0.0.1",
            "port": 8080,
            "target": {"type": "runtime", "id": "app-runtime"}
          }],
          "components": [],
          "runtime_targets": [{
            "id": "app-runtime",
            "type": "frankenphp",
            "reference": "demo",
            "php": {"version": "8.5", "build_profile": "shared", "thread_safety": "zts"}
          }],
          "maintenance": {
            "scope": "site",
            "adapter": "http",
            "endpoint": {"base_url": "http://127.0.0.1:8080", "status": "/status", "update": "/update"},
            "authentication": {"type": "none"},
            "aggregation": "all_required"
          }
        }
        JSON
        );
    }
}
