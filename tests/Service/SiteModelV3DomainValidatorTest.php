<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\SiteModelV3DomainValidator;
use PHPUnit\Framework\TestCase;
use stdClass;

final class SiteModelV3DomainValidatorTest extends TestCase
{
    private SiteModelV3DomainValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new SiteModelV3DomainValidator();
    }

    public function testAcceptsValidSiteDocument(): void
    {
        self::assertSame([], $this->validator->validate($this->validDocument()));
    }

    public function testRejectsLegacyModeAndComponents(): void
    {
        $document = $this->validDocument();
        $document->mode = 'MONO';
        $document->components = [];

        self::assertStringContainsString('mode ni components', implode(' ', $this->validator->validate($document)));
    }

    public function testRejectsDuplicateHostnameOnSameListenerCaseInsensitively(): void
    {
        $document = $this->validDocument();
        $duplicate = clone $document->virtual_hosts[0];
        $duplicate->id = 'web-alt';
        $duplicate->hostnames = ['EXAMPLE.test'];
        $document->virtual_hosts[] = $duplicate;

        self::assertStringContainsString(
            'même listener',
            implode(' ', $this->validator->validate($document))
        );
    }

    public function testRejectsUnknownRuntimeReference(): void
    {
        $document = $this->validDocument();
        $document->virtual_hosts[0]->target->id = 'missing';

        self::assertStringContainsString(
            'runtime cible inconnu',
            implode(' ', $this->validator->validate($document))
        );
    }

    public function testRejectsComponentTarget(): void
    {
        $document = $this->validDocument();
        $document->virtual_hosts[0]->target->type = 'component';

        self::assertStringContainsString(
            'seul le type runtime',
            implode(' ', $this->validator->validate($document))
        );
    }

    public function testRejectsDuplicateRuntimeIds(): void
    {
        $document = $this->validDocument();
        $document->runtime_targets[] = clone $document->runtime_targets[0];

        self::assertStringContainsString(
            'identifiant dupliqué',
            implode(' ', $this->validator->validate($document))
        );
    }

    public function testRejectsRelativeDocumentRoot(): void
    {
        $document = $this->validDocument();
        $document->virtual_hosts[0]->document_root = 'sites/public';

        self::assertStringContainsString(
            'document_root: chemin absolu natif requis',
            implode(' ', $this->validator->validate($document))
        );
    }

    public function testAcceptsWindowsDocumentRoot(): void
    {
        $document = $this->validDocument();
        $document->virtual_hosts[0]->document_root = 'C:\\\\Sites\\\\Public';

        self::assertSame([], $this->validator->validate($document));
    }

    public function testRejectsNonSiteMaintenanceScope(): void
    {
        $document = $this->validDocument();
        $document->maintenance->scope = 'component';

        self::assertStringContainsString(
            'propriété legacy interdite',
            implode(' ', $this->validator->validate($document))
        );
    }

    public function testRejectsLegacyMaintenanceAdapter(): void
    {
        $document = $this->validDocument();
        $document->maintenance->adapter = 'none';

        self::assertStringContainsString(
            'propriété legacy interdite',
            implode(' ', $this->validator->validate($document))
        );
    }

    public function testRejectsNonStandardMaintenanceEndpoint(): void
    {
        $document = $this->validDocument();
        $document->maintenance->endpoint = '/maintenance';

        self::assertStringContainsString(
            'endpoint standard absent ou invalide',
            implode(' ', $this->validator->validate($document))
        );
    }

    private function validDocument(): stdClass
    {
        return json_decode(<<<'JSON'
        {
          "schema_version": 3,
          "site": {"id": "public-site", "name": "Public site", "protected": true},
          "virtual_hosts": [{
            "id": "web",
            "hostnames": ["example.test"],
            "scheme": "https",
            "bind": "127.0.0.1",
            "port": 443,
            "target": {"type": "runtime", "id": "frankenphp-85"},
            "document_root": "/srv/sites/public-site/public",
            "tls": {"mode": "internal"}
          }],
          "runtime_targets": [{
            "id": "frankenphp-85",
            "type": "frankenphp",
            "reference": "local:frankenphp-php85",
            "php": {"version": "8.5.1", "build_profile": "static", "thread_safety": "zts"}
          }],
          "maintenance": {"contract": "frankenphp-admin-maintenance-v1", "endpoint": "/.well-known/frankenphp-admin/maintenance"}
        }
        JSON
        );
    }
}
