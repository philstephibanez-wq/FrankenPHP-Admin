<?php

declare(strict_types=1);

namespace App\Runtime\Distribution;

use RuntimeException;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;

final readonly class DistributionAcquisitionService
{
    private const MAX_DOWNLOAD_BYTES = 536870912;

    public function __construct(
        private HttpClientInterface $httpClient,
    ) {
    }

    public function acquire(DistributionCandidate $candidate, string $stagingDirectory): AcquiredDistribution
    {
        if (!$candidate->canAcquire || $candidate->digest === null) {
            throw new RuntimeException('Acquisition refusée : candidat non téléchargeable ou sans digest SHA-256 officiel.');
        }

        if (parse_url($candidate->sourceUri, PHP_URL_HOST) !== 'github.com') {
            throw new RuntimeException('Acquisition refusée : l’URL initiale ne provient pas de github.com.');
        }

        $directory = realpath($stagingDirectory);
        if ($directory === false || !is_dir($directory) || !is_writable($directory)) {
            throw new RuntimeException('Le répertoire de staging doit exister et être accessible en écriture.');
        }

        $temporaryPath = $directory . DIRECTORY_SEPARATOR . '.frankenphp-' . bin2hex(random_bytes(16)) . '.part';
        $handle = fopen($temporaryPath, 'xb');
        if ($handle === false) {
            throw new RuntimeException('Impossible de créer le fichier temporaire de staging.');
        }

        $hashContext = hash_init('sha256');
        $size = 0;
        $completed = false;

        try {
            $response = $this->httpClient->request('GET', $candidate->sourceUri, [
                'headers' => [
                    'Accept' => 'application/octet-stream',
                    'User-Agent' => 'FrankenPHP-Admin',
                ],
                'timeout' => 15.0,
                'max_duration' => 300.0,
                'max_redirects' => 3,
            ]);

            if ($response->getStatusCode() !== 200) {
                throw new RuntimeException(sprintf(
                    'Téléchargement refusé : GitHub a retourné HTTP %d.',
                    $response->getStatusCode()
                ));
            }

            $finalUrl = $response->getInfo('url');
            $finalHost = is_string($finalUrl) ? parse_url($finalUrl, PHP_URL_HOST) : null;
            if (!is_string($finalHost) || !in_array($finalHost, [
                'github.com',
                'release-assets.githubusercontent.com',
                'objects.githubusercontent.com',
            ], true)) {
                throw new RuntimeException('Téléchargement refusé : hôte final non autorisé.');
            }

            foreach ($this->httpClient->stream($response, 300.0) as $chunk) {
                if ($chunk->isTimeout()) {
                    throw new RuntimeException('Délai maximal de téléchargement dépassé.');
                }

                $data = $chunk->getContent();
                if ($data === '') {
                    continue;
                }

                $size += strlen($data);
                if ($size > self::MAX_DOWNLOAD_BYTES) {
                    throw new RuntimeException('Téléchargement refusé : taille maximale de 512 Mio dépassée.');
                }

                hash_update($hashContext, $data);
                $this->writeAll($handle, $data);
            }

            if (!fflush($handle)) {
                throw new RuntimeException('Impossible de vider le tampon du fichier téléchargé.');
            }

            fclose($handle);
            $handle = false;

            $actualDigest = 'sha256:' . hash_final($hashContext);
            if (!hash_equals($candidate->digest, $actualDigest)) {
                throw new RuntimeException(sprintf(
                    'Échec du contrôle SHA-256 : attendu %s, obtenu %s.',
                    $candidate->digest,
                    $actualDigest
                ));
            }

            $finalPath = $directory . DIRECTORY_SEPARATOR . hash('sha256', $candidate->id) . '-' . substr(hash('sha256', $candidate->digest), 0, 16) . '.artifact';
            if (file_exists($finalPath) || !rename($temporaryPath, $finalPath)) {
                throw new RuntimeException('Promotion staging refusée : le fichier cible existe déjà ou le renommage a échoué.');
            }

            $completed = true;

            return new AcquiredDistribution(
                candidateId: $candidate->id,
                path: $finalPath,
                digest: $actualDigest,
                size: $size,
                operatingSystem: $candidate->operatingSystem,
                verification: DistributionVerificationState::CHECKSUM_VERIFIED,
            );
        } catch (TransportExceptionInterface $exception) {
            throw new RuntimeException('Erreur réseau pendant le téléchargement de la distribution.', 0, $exception);
        } catch (Throwable $exception) {
            if ($exception instanceof RuntimeException) {
                throw $exception;
            }

            throw new RuntimeException('Échec de l’acquisition de la distribution.', 0, $exception);
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }

            if (!$completed && is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }
    }

    /**
     * @param resource $handle
     */
    private function writeAll($handle, string $data): void
    {
        $length = strlen($data);
        $offset = 0;

        while ($offset < $length) {
            $written = fwrite($handle, substr($data, $offset));
            if ($written === false || $written === 0) {
                throw new RuntimeException('Écriture incomplète du fichier téléchargé.');
            }

            $offset += $written;
        }
    }
}
