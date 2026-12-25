<?php

declare(strict_types=1);

namespace App\Runtime\Distribution;

use App\Platform\Model\PlatformInfo;
use App\Runtime\Registry\RuntimeRegistryService;

final readonly class RuntimeInstallationWorkflow
{
    public function __construct(
        private RuntimeInstallationService $installationService,
        private FrankenPhpRuntimeInspector $runtimeInspector,
        private RuntimeRegistryService $runtimeRegistry,
    ) {
    }

    /**
     * @return array{installation: InstalledRuntimeDistribution, inspection: RuntimeInspection, registry_entry: array<string, mixed>}
     */
    public function installInspectAndRegister(
        RuntimeInspection $sourceInspection,
        string $candidateId,
        string $expectedFrankenPhpVersion,
        string $runtimeRoot,
        PlatformInfo $platform,
        ?VerifiedDistributionExtraction $extraction = null,
    ): array {
        $installation = $this->installationService->install(
            $sourceInspection,
            $runtimeRoot,
            $extraction,
        );

        $installedInspection = $this->runtimeInspector->inspectInstalled(
            $installation,
            $sourceInspection,
            $expectedFrankenPhpVersion,
            $platform,
        );

        $registryEntry = $this->runtimeRegistry->register(
            $installedInspection,
            $candidateId,
        );

        return [
            'installation' => $installation,
            'inspection' => $installedInspection,
            'registry_entry' => $registryEntry,
        ];
    }
}
