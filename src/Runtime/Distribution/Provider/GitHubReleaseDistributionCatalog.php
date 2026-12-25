<?php

declare(strict_types=1);

namespace App\Runtime\Distribution\Provider;

use App\Platform\Model\Architecture;
use App\Platform\Model\OperatingSystem;
use App\Platform\Model\PlatformInfo;
use App\Runtime\Distribution\DistributionCandidate;
use App\Runtime\Distribution\DistributionCatalogInterface;
use App\Runtime\Distribution\DistributionKind;
use App\Runtime\Distribution\DistributionVerificationState;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use RuntimeException;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class GitHubReleaseDistributionCatalog implements DistributionCatalogInterface
{
    private const API_URL = 'https://api.github.com/repos/php/frankenphp/releases/latest';

    public function __construct(
        private HttpClientInterface $httpClient,
    ) {
    }

    public function findAvailable(PlatformInfo $platform): array
    {
        if ($platform->operatingSystem === OperatingSystem::UNKNOWN
            || $platform->architecture === Architecture::UNKNOWN) {
            return [];
        }

        try {
            $response = $this->httpClient->request('GET', self::API_URL, [
                'headers' => [
                    'Accept' => 'application/vnd.github+json',
                    'X-GitHub-Api-Version' => '2022-11-28',
                    'User-Agent' => 'FrankenPHP-Admin',
                ],
                'timeout' => 10.0,
                'max_duration' => 15.0,
                'max_redirects' => 0,
            ]);

            $statusCode = $response->getStatusCode();
            if ($statusCode !== 200) {
                throw new RuntimeException(sprintf(
                    'GitHub Releases a retourné HTTP %d.',
                    $statusCode
                ));
            }

            $release = $response->toArray(false);
        } catch (TransportExceptionInterface $exception) {
            throw new RuntimeException('Impossible de contacter GitHub Releases.', 0, $exception);
        } catch (DecodingExceptionInterface $exception) {
            throw new RuntimeException('La réponse GitHub Releases contient un JSON invalide.', 0, $exception);
        }

        return $this->mapRelease($release, $platform);
    }

    /**
     * @param array<string, mixed> $release
     * @return list<DistributionCandidate>
     */
    private function mapRelease(array $release, PlatformInfo $platform): array
    {
        $tag = $release['tag_name'] ?? null;
        $assets = $release['assets'] ?? null;

        if (!is_string($tag) || !is_array($assets)) {
            throw new RuntimeException('La réponse GitHub Releases ne respecte pas le format attendu.');
        }

        $version = ltrim($tag, 'vV');
        if (preg_match('/^[0-9]+\.[0-9]+\.[0-9]+(?:[-+][0-9A-Za-z.-]+)?$/', $version) !== 1) {
            throw new RuntimeException(sprintf('Version FrankenPHP non reconnue : %s.', $tag));
        }

        $candidates = [];
        foreach ($assets as $asset) {
            if (!is_array($asset)) {
                continue;
            }

            $name = $asset['name'] ?? null;
            $downloadUrl = $asset['browser_download_url'] ?? null;
            if (!is_string($name) || !is_string($downloadUrl) || !$this->matchesPlatform($name, $platform)) {
                continue;
            }

            if (parse_url($downloadUrl, PHP_URL_SCHEME) !== 'https') {
                continue;
            }

            $reference = $tag . ':' . $name;
            $digest = $asset['digest'] ?? null;
            if (!is_string($digest) || preg_match('/^sha256:[a-f0-9]{64}$/', $digest) !== 1) {
                $digest = null;
            }

            $candidates[] = new DistributionCandidate(
                id: 'github-release:' . $reference,
                kind: DistributionKind::NATIVE_BINARY,
                frankenPhpVersion: $version,
                phpVersion: null,
                operatingSystem: $platform->operatingSystem,
                architecture: $platform->architecture,
                sourceUri: $downloadUrl,
                reference: $reference,
                digest: $digest,
                verification: DistributionVerificationState::UNVERIFIED,
                canAcquire: true,
                canInstall: false,
            );
        }

        return $candidates;
    }

    private function matchesPlatform(string $assetName, PlatformInfo $platform): bool
    {
        $name = strtolower($assetName);

        $osPattern = match ($platform->operatingSystem) {
            OperatingSystem::LINUX => '/^frankenphp-linux-/',
            OperatingSystem::WINDOWS => '/^frankenphp-windows-/',
            OperatingSystem::MACOS => '/^frankenphp-(?:macos|darwin)-/',
            OperatingSystem::UNKNOWN => '/\A(?!)\z/',
        };

        if (preg_match($osPattern, $name) !== 1) {
            return false;
        }

        $architecturePattern = match ($platform->architecture) {
            Architecture::X86_64 => '/(?:^|[-_])(?:x86_64|amd64)(?:[-_.]|$)/',
            Architecture::ARM64 => '/(?:^|[-_])(?:aarch64|arm64)(?:[-_.]|$)/',
            Architecture::X86 => '/(?:^|[-_])(?:i386|i686|x86)(?:[-_.]|$)/',
            Architecture::ARM => '/(?:^|[-_])(?:armv7|armv7l|arm)(?:[-_.]|$)/',
            Architecture::UNKNOWN => '/\A(?!)\z/',
        };

        return preg_match($architecturePattern, $name) === 1;
    }
}
