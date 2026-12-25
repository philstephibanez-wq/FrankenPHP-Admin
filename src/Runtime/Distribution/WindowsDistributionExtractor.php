<?php

declare(strict_types=1);

namespace App\Runtime\Distribution;

use App\Platform\Model\OperatingSystem;
use RuntimeException;
use ZipArchive;

final readonly class WindowsDistributionExtractor
{
    private const MAX_ARCHIVE_BYTES = 536870912;
    private const MAX_UNCOMPRESSED_BYTES = 536870912;
    private const MAX_FILES = 64;
    private const MAX_FILE_BYTES = 268435456;

    public function extract(AcquiredDistribution $distribution, string $stagingDirectory): VerifiedDistributionExtraction
    {
        if ($distribution->operatingSystem !== OperatingSystem::WINDOWS) {
            throw new RuntimeException('Extraction refusée : cette opération est réservée aux distributions Windows.');
        }

        if ($distribution->verification !== DistributionVerificationState::ATTESTATION_VERIFIED) {
            throw new RuntimeException('Extraction refusée : l’archive doit être attestée avant extraction.');
        }

        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('L’extension PHP ext-zip est requise pour extraire les distributions Windows.');
        }

        $archivePath = realpath($distribution->path);
        if ($archivePath === false || !is_file($archivePath) || !is_readable($archivePath)) {
            throw new RuntimeException('L’archive Windows attestée est absente ou illisible.');
        }

        $archiveSize = filesize($archivePath);
        $archiveDigest = 'sha256:' . hash_file('sha256', $archivePath);
        if (!is_int($archiveSize) || $archiveSize > self::MAX_ARCHIVE_BYTES || !hash_equals($distribution->digest, $archiveDigest)) {
            throw new RuntimeException('L’archive Windows dépasse la taille autorisée ou son digest ne correspond plus à l’attestation.');
        }

        $baseDirectory = realpath($stagingDirectory);
        if ($baseDirectory === false || !is_dir($baseDirectory) || !is_writable($baseDirectory)) {
            throw new RuntimeException('Le répertoire de staging doit exister et être accessible en écriture.');
        }

        $temporaryDirectory = $baseDirectory . DIRECTORY_SEPARATOR . '.frankenphp-extract-' . bin2hex(random_bytes(16)) . '.part';
        if (!mkdir($temporaryDirectory, 0700)) {
            throw new RuntimeException('Impossible de créer le répertoire temporaire d’extraction.');
        }

        $zip = new ZipArchive();
        $opened = false;
        $promoted = false;

        try {
            if ($zip->open($archivePath, ZipArchive::RDONLY) !== true) {
                throw new RuntimeException('L’archive Windows n’est pas un ZIP valide.');
            }
            $opened = true;

            if ($zip->numFiles < 1 || $zip->numFiles > self::MAX_FILES) {
                throw new RuntimeException('L’archive contient un nombre de fichiers non autorisé.');
            }

            $totalUncompressed = 0;
            $fileDigests = [];
            $hasExecutable = false;

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);
                if (!is_array($stat) || !is_string($stat['name'] ?? null) || !is_int($stat['size'] ?? null)) {
                    throw new RuntimeException('Entrée ZIP invalide.');
                }

                $name = $stat['name'];
                $size = $stat['size'];
                if (preg_match('/\A[A-Za-z0-9][A-Za-z0-9._+-]{0,127}\z/', $name) !== 1
                    || str_contains($name, '..')
                    || $size < 0
                    || $size > self::MAX_FILE_BYTES) {
                    throw new RuntimeException('Nom ou taille de fichier refusé dans l’archive Windows.');
                }

                $opsys = 0;
                $attributes = 0;
                if ($zip->getExternalAttributesIndex($index, $opsys, $attributes)
                    && $opsys === ZipArchive::OPSYS_UNIX) {
                    $fileType = ($attributes >> 16) & 0170000;
                    if ($fileType !== 0 && $fileType !== 0100000) {
                        throw new RuntimeException('L’archive contient un type de fichier spécial ou un lien symbolique interdit.');
                    }
                }

                $totalUncompressed += $size;
                if ($totalUncompressed > self::MAX_UNCOMPRESSED_BYTES) {
                    throw new RuntimeException('Taille décompressée totale supérieure à 512 Mio.');
                }

                $stream = $zip->getStream($name);
                if ($stream === false) {
                    throw new RuntimeException('Impossible de lire une entrée de l’archive Windows.');
                }

                $targetPath = $temporaryDirectory . DIRECTORY_SEPARATOR . $name;
                $target = fopen($targetPath, 'xb');
                if ($target === false) {
                    fclose($stream);
                    throw new RuntimeException('Impossible de créer un fichier extrait.');
                }

                $hash = hash_init('sha256');
                $writtenTotal = 0;
                try {
                    while (!feof($stream)) {
                        $chunk = fread($stream, 65536);
                        if ($chunk === false) {
                            throw new RuntimeException('Erreur de lecture pendant l’extraction ZIP.');
                        }
                        if ($chunk === '') {
                            continue;
                        }

                        $writtenTotal += strlen($chunk);
                        if ($writtenTotal > $size || $writtenTotal > self::MAX_FILE_BYTES) {
                            throw new RuntimeException('Une entrée ZIP dépasse sa taille déclarée.');
                        }

                        hash_update($hash, $chunk);
                        $this->writeAll($target, $chunk);
                    }

                    if ($writtenTotal !== $size || !fflush($target)) {
                        throw new RuntimeException('Taille extraite incohérente ou vidage du fichier impossible.');
                    }
                } finally {
                    fclose($stream);
                    fclose($target);
                }

                $fileDigests[$name] = 'sha256:' . hash_final($hash);
                if (strtolower($name) === 'frankenphp.exe') {
                    $hasExecutable = true;
                }
            }

            if (!$hasExecutable) {
                throw new RuntimeException('L’archive Windows ne contient pas frankenphp.exe à sa racine.');
            }

            ksort($fileDigests, SORT_STRING);
            $finalDirectory = $baseDirectory . DIRECTORY_SEPARATOR . 'frankenphp-' . substr(hash('sha256', $distribution->digest), 7, 24);
            if (file_exists($finalDirectory) || !rename($temporaryDirectory, $finalDirectory)) {
                throw new RuntimeException('Promotion de l’extraction refusée : le répertoire cible existe déjà ou le renommage a échoué.');
            }

            $promoted = true;
            $executablePath = $finalDirectory . DIRECTORY_SEPARATOR . 'frankenphp.exe';
            $executableDigest = $fileDigests['frankenphp.exe'];

            return new VerifiedDistributionExtraction(
                sourceArtifactDigest: $archiveDigest,
                directory: $finalDirectory,
                executablePath: $executablePath,
                executableDigest: $executableDigest,
                fileDigests: $fileDigests,
            );
        } finally {
            if ($opened) {
                $zip->close();
            }
            if (!$promoted && is_dir($temporaryDirectory)) {
                $this->removeDirectory($temporaryDirectory);
            }
        }
    }

    /**
     * @param resource $target
     */
    private function writeAll($target, string $data): void
    {
        $offset = 0;
        $length = strlen($data);
        while ($offset < $length) {
            $written = fwrite($target, substr($data, $offset));
            if ($written === false || $written === 0) {
                throw new RuntimeException('Écriture incomplète pendant l’extraction ZIP.');
            }
            $offset += $written;
        }
    }

    private function removeDirectory(string $directory): void
    {
        foreach (new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS) as $entry) {
            if ($entry->isDir() && !$entry->isLink()) {
                $this->removeDirectory($entry->getPathname());
                continue;
            }
            unlink($entry->getPathname());
        }
        rmdir($directory);
    }
}
