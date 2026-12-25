<?php

declare(strict_types=1);

namespace App\Tests\Runtime\Distribution;

use App\Platform\Process\ExecutableResolver;
use App\Platform\Model\OperatingSystem;
use App\Platform\Process\ProcessExecutorInterface;
use App\Platform\Process\ProcessResult;
use App\Runtime\Distribution\AcquiredDistribution;
use App\Runtime\Distribution\DistributionVerificationState;
use App\Runtime\Distribution\GitHubAttestationVerifier;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class GitHubAttestationVerifierTest extends TestCase
{
    private string $artifactPath = '';
    private string $digest;

    protected function setUp(): void
    {
        $artifactPath = tempnam(sys_get_temp_dir(), 'frankenphp-attestation-');
        self::assertIsString($artifactPath);
        $this->artifactPath = $artifactPath;
        file_put_contents($this->artifactPath, 'verified-artifact');
        $this->digest = 'sha256:' . hash_file('sha256', $this->artifactPath);
    }

    protected function tearDown(): void
    {
        if (is_file($this->artifactPath)) {
            unlink($this->artifactPath);
        }
    }

    public function testSuccessfulGitHubVerificationMustReferenceExactArtifactDigest(): void
    {
        $sha256 = substr($this->digest, 7);
        $json = json_encode([[
            'verificationResult' => [
                'statement' => [
                    'subject' => [['digest' => ['sha256' => $sha256]]],
                ],
            ],
        ]], JSON_THROW_ON_ERROR);
        $verifier = $this->verifier(new ProcessResult(0, $json, ''));

        $verified = $verifier->verify($this->distribution());

        self::assertSame(DistributionVerificationState::ATTESTATION_VERIFIED, $verified->verification);
        self::assertSame($this->digest, $verified->digest);
    }

    public function testSuccessfulCliExitWithoutMatchingSubjectIsRejected(): void
    {
        $json = json_encode([[
            'verificationResult' => [
                'statement' => [
                    'subject' => [['digest' => ['sha256' => str_repeat('0', 64)]]],
                ],
            ],
        ]], JSON_THROW_ON_ERROR);
        $verifier = $this->verifier(new ProcessResult(0, $json, ''));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('ne référence pas le digest exact');
        $verifier->verify($this->distribution());
    }

    public function testOldGitHubCliIsRejectedBeforeAttestationVerification(): void
    {
        $verifier = $this->verifier(new ProcessResult(0, 'verification should not run', ''), '2.101.0');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('GitHub CLI >= 2.102.0 est requis');
        $verifier->verify($this->distribution());
    }

    public function testNonZeroGitHubCliExitIsRejected(): void
    {
        $verifier = $this->verifier(new ProcessResult(1, '', 'verification failed'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Échec de la vérification cryptographique');
        $verifier->verify($this->distribution());
    }

    private function verifier(ProcessResult $result, string $ghVersion = '2.102.0'): GitHubAttestationVerifier
    {
        $executor = new class($result, $ghVersion) implements ProcessExecutorInterface {
            public function __construct(
                private readonly ProcessResult $result,
                private readonly string $ghVersion,
            ) {
            }

            public function run(
                array $command,
                ?string $workingDirectory = null,
                array $environment = [],
                ?float $timeout = 30.0,
            ): ProcessResult {
                if (($command[1] ?? null) === '--version') {
                    return new ProcessResult(0, 'gh version ' . $this->ghVersion . ' (2026-10-01)', '');
                }

                $requiredArguments = [
                    '--repo',
                    '--signer-workflow',
                    'php/frankenphp/.github/workflows/static.yaml',
                    'php/frankenphp',
                    '--predicate-type',
                    'https://slsa.dev/provenance/v1',
                ];
                foreach ($requiredArguments as $requiredArgument) {
                    if (!in_array($requiredArgument, $command, true)) {
                        throw new RuntimeException(sprintf(
                            'Unexpected GitHub CLI command: missing "%s".',
                            $requiredArgument
                        ));
                    }
                }

                return $this->result;
            }
        };

        return new GitHubAttestationVerifier(new ExecutableResolver(), $executor, PHP_BINARY);
    }

    private function distribution(): AcquiredDistribution
    {
        return new AcquiredDistribution(
            'github-release:test',
            $this->artifactPath,
            $this->digest,
            (int) filesize($this->artifactPath),
            OperatingSystem::LINUX,
            DistributionVerificationState::CHECKSUM_VERIFIED,
        );
    }
}
