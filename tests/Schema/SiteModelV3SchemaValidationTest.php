<?php

declare(strict_types=1);

namespace App\Tests\Schema;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\TestCase;
use stdClass;

final class SiteModelV3SchemaValidationTest extends TestCase
{
    private Validator $validator;

    protected function setUp(): void
    {
        $this->validator = new Validator(null, 20, false);
    }

    public function testValidV3Fixture(): void
    {
        $this->assertValid($this->fixture());
    }

    public function testRejectsLegacyMode(): void
    {
        $document = $this->fixture();
        $document->site->mode = 'MONO';

        $this->assertInvalid($document);
    }

    public function testRejectsLegacyComponents(): void
    {
        $document = $this->fixture();
        $document->components = [];

        $this->assertInvalid($document);
    }

    public function testRejectsComponentTarget(): void
    {
        $document = $this->fixture();
        $document->virtual_hosts[0]->target->type = 'component';

        $this->assertInvalid($document);
    }

    public function testRejectsLegacyMaintenanceAdapter(): void
    {
        $document = $this->fixture();
        $document->maintenance = (object) ['scope' => 'site', 'adapter' => 'none'];

        $this->assertInvalid($document);
    }

    public function testRejectsNonStandardMaintenanceEndpoint(): void
    {
        $document = $this->fixture();
        $document->maintenance->endpoint = '/maintenance';

        $this->assertInvalid($document);
    }

    public function testRejectsMissingVirtualHostDocumentRoot(): void
    {
        $document = $this->fixture();
        unset($document->virtual_hosts[0]->document_root);

        $this->assertInvalid($document);
    }

    public function testRejectsRelativeVirtualHostDocumentRoot(): void
    {
        $document = $this->fixture();
        $document->virtual_hosts[0]->document_root = '../outside';

        $this->assertInvalid($document);
    }

    public function testRejectsWrongSchemaVersion(): void
    {
        $document = $this->fixture();
        $document->schema_version = 2;

        $this->assertInvalid($document);
    }

    private function fixture(): stdClass
    {
        $path = __DIR__ . '/../../tests/Fixtures/Schema/site-v3.valid.json';
        $content = file_get_contents($path);
        self::assertNotFalse($content);

        $document = json_decode($content);
        self::assertInstanceOf(stdClass::class, $document);

        return $document;
    }

    private function assertValid(stdClass $document): void
    {
        $schema = $this->loadSchema();
        $result = $this->validator->validate($document, $schema);

        self::assertTrue(
            $result->isValid(),
            $result->error() === null
                ? 'Site V3 document is invalid.'
                : (new ErrorFormatter())->formatOutput($result->error(), 'verbose')
        );
    }

    private function assertInvalid(stdClass $document): void
    {
        $result = $this->validator->validate($document, $this->loadSchema());
        self::assertFalse($result->isValid());
    }

    private function loadSchema(): stdClass
    {
        $path = __DIR__ . '/../../schemas/site-v3.schema.json';
        $content = file_get_contents($path);
        self::assertNotFalse($content);

        $schema = json_decode($content);
        self::assertInstanceOf(stdClass::class, $schema);

        return $schema;
    }
}
