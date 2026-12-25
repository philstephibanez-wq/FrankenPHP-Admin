# FrankenPHP Distribution Discovery — Contract V1

**Status:** architecture contract; native discovery, checksum-checked acquisition, GitHub attestation verification and embedded-runtime inspection partially implemented  
**Scope:** discovery and verification of managed FrankenPHP distributions  
**Related:** [PHP Runtime Management](PHP_RUNTIME_MANAGEMENT.md), [Site Model V3](SITE_MODEL_V3.md)

## 1. Purpose

The runtime inventory must be based on verifiable FrankenPHP distributions, not on arbitrary PHP executables or a hard-coded PHP version list.

Discovery is platform-specific. A candidate is selectable only when its distribution form is supported on the current operating system and CPU architecture and the provider can supply sufficient evidence to identify the embedded PHP runtime.

## 2. Distribution forms

V1 distinguishes three forms:

| Form | Description | Identity |
|---|---|---|
| `native_binary` | Standalone FrankenPHP executable/archive supplied by the official release channel | Release, OS, architecture, asset and verified artifact identity |
| `container_image` | Official FrankenPHP image | Registry, repository, tag, platform manifest and immutable digest |
| `custom_build` | Build produced from a declared FrankenPHP source revision and build profile | Source revision, build recipe, toolchain and resulting artifact digest |

System PHP packages are not managed runtime distributions. Composer's PHP interpreter is a separate tooling prerequisite.

Third-party package repositories are not added automatically. A future package provider requires a separately reviewed trust and installation contract.

## 3. Provider contract

A provider must return structured candidates and explicit capabilities. It must not infer a PHP version from a FrankenPHP tag.

Each candidate records:
- stable candidate identifier;
- distribution form;
- FrankenPHP version or source revision;
- PHP version, or `unknown` until the artifact is inspected;
- supported OS and architecture;
- source URL and publisher;
- asset name or image reference;
- digest/checksum and signature/attestation state when available;
- whether installation, verification and rollback are supported;
- retrieval timestamp and metadata source.

A candidate with unknown PHP version cannot satisfy a user's requested PHP version. It may be downloaded into a quarantine/staging area and inspected, but must not be registered or assigned to a Site before verification.

## 4. Native release binaries

The official FrankenPHP release channel provides standalone binaries for supported platforms. The latest release binaries may be rebuilt daily to incorporate PHP security fixes. Consequently, checksums for the latest-release asset names can change; a mutable latest-release URL is not a reproducible installation reference.

The provider must:
1. resolve a concrete release and exact asset;
2. download to a staging path, never directly over an installed runtime;
3. verify the publisher's GitHub artifact attestation when available;
4. compute and record the actual digest;
5. run the candidate's version command in a controlled inspection step;
6. verify the embedded PHP version and platform;
7. atomically promote and register only after all checks pass.

For reproducible deployments, retain a verified artifact in the local artifact store or use an immutable image digest. Never treat a mutable release URL or image tag as an immutable artifact identity.

## 5. Container images

Official image tags encode FrankenPHP version, PHP version and OS variant. Tags are discovery labels, not immutable identities. The provider must resolve the requested tag to a platform-specific manifest digest and record both.

A container candidate is installable only when a compatible container engine is detected and its local daemon is usable. Discovery must not install Docker, enable a service, start a daemon or change user group membership.

The installer must distinguish an image from a native executable. It must not register an image as a local executable path.

## 6. Version selection

The initial installer asks for one or more PHP versions. PHP 8.5 may be preselected only when at least one verified candidate matching the current platform and supported distribution form is available.

The candidate list is generated from provider metadata at installation time. No PHP version is hard-coded as universally available.

After acquisition, the installer must verify the embedded PHP version from the actual artifact. A mismatch aborts registration and leaves the existing runtime inventory unchanged.

Different PHP versions require distinct compatible FrankenPHP distributions/builds unless a provider proves a supported alternative. One standard FrankenPHP binary must not be modelled as switching its embedded PHP version per Site.

## 7. Runtime registry

The registry stores verified installed runtime instances, not merely catalog candidates. Each entry includes:
- runtime instance ID;
- distribution form and provider;
- local executable path or immutable image digest;
- FrankenPHP version;
- verified embedded PHP version;
- OS and architecture;
- build profile and thread-safety mode when observable;
- extension inventory with its inspection source;
- artifact digest and verification evidence;
- installation timestamp and registry schema version.

The registry is local to one FrankenPHP Admin installation. Windows and Debian/WSL installations must not share registry files or paths.

Registry writes are atomic and versioned. Existing entries are not overwritten on an identity collision. Failed verification must not create a selectable runtime.

## 8. Read-only and installation boundaries

Catalog discovery and runtime inspection do not install packages, alter services, edit Caddy configuration or modify existing runtime files.

Acquisition and installation are separate explicit operations. They use staging, integrity verification, backups where replacement is unavoidable, journaling and post-install verification.

During the current phase, no OS service operation is permitted. Installing or inspecting a FrankenPHP distribution must not install, edit, enable, disable, start, stop, restart or reload systemd or Windows SCM services.

## 9. Acceptance criteria

- Catalog results are platform/architecture specific and source-attributed.
- Unknown embedded PHP versions are not selectable.
- PHP 8.5 is a default only when a compatible candidate is discovered.
- Native binaries, container images and custom builds remain distinct types.
- Mutable release assets and image tags are not treated as immutable digests.
- Attestation/checksum evidence is retained when available.
- Installed runtime registration occurs only after embedded PHP version verification.
- Registry storage is local, atomic and independent per installation.
- No service mutation occurs in discovery, acquisition or verification.

## 10. GitHub artifact attestation verification

`GitHubAttestationVerifier` invokes the locally installed GitHub CLI with:
- `gh attestation verify <artifact> --repo php/frankenphp --signer-workflow <platform-workflow>`;
- the SLSA provenance v1 predicate type;
- JSON output for an additional subject-digest equality check.

The verifier refuses to proceed unless the staging artifact is still readable and its SHA-256 matches the digest recorded at acquisition time. A non-zero CLI exit, invalid JSON, empty attestation result or subject digest mismatch fails closed.

The signer workflow is constrained by platform:
- Linux/macOS: `php/frankenphp/.github/workflows/static.yaml`;
- Windows: `php/frankenphp/.github/workflows/windows.yaml`.

GitHub CLI **2.102.0 or newer** is required. Versions up to 2.101.0 had a `--signer-workflow` prefix-matching vulnerability (GHSA-wjmr-j3rp-mh2g). The verifier checks the installed CLI version before invoking attestation verification. GitHub CLI must be installed separately; this verifier does not install it or alter system services.

The verification result is evidence for the staged artifact only. It does not install the distribution or register a runtime.

## 11. Embedded runtime inspection

`FrankenPhpRuntimeInspector` inspects only an artifact already marked `ATTESTATION_VERIFIED`. It re-hashes the staged file before execution and refuses any digest change.

For a native executable, it runs:
- `frankenphp version` to identify and compare the FrankenPHP version with the expected release;
- `frankenphp php-cli -r` to query `PHP_VERSION`, `PHP_VERSION_ID`, `PHP_ZTS`, `PHP_SAPI` and `get_loaded_extensions()`.

The resulting `RuntimeInspection` records the detected FrankenPHP/PHP versions, thread-safety mode, SAPI, extensions, platform and verified artifact digest. It does not install or register a runtime.

On Linux/macOS, the executable inspected must currently be the exact same filesystem object as the attested artifact. This deliberately excludes archive extraction on those platforms in this iteration.

The process is time-limited, but it is not yet isolated in an OS sandbox. The artifact is attested by the upstream publisher before execution; production-grade sandboxing remains a hardening requirement.

## 12. Windows ZIP extraction

The official Windows release asset is a ZIP containing `frankenphp.exe` and its runtime DLLs at the archive root. The release attestation covers the ZIP archive, not an extracted executable as a separate subject.

`WindowsDistributionExtractor` therefore:
- accepts only Windows artifacts already marked `ATTESTATION_VERIFIED`;
- rechecks the archive SHA-256 immediately before extraction;
- requires PHP `ext-zip` and never shells out to PowerShell or an external extractor;
- limits the compressed archive to 512 MiB, the total uncompressed payload to 512 MiB, each file to 256 MiB and the entry count to 64;
- accepts only simple root-level file names, rejects path separators, traversal names, directory entries, symbolic links and special Unix file types;
- requires a root-level `frankenphp.exe`;
- streams each entry to a private temporary directory and computes a SHA-256 for every extracted file;
- promotes the completed directory atomically and returns a `VerifiedDistributionExtraction` binding the executable digest and file manifest to the attested archive digest.

The inspector accepts a Windows executable only when the extraction result matches the archive digest, executable path, directory and recorded executable digest. It re-hashes the executable immediately before running it.

The application currently checks for `ext-zip` at extraction time and fails with an explicit prerequisite message when absent. The Windows prerequisite installer must ensure this extension is available before offering native ZIP installation. Extraction does not install services, change PATH or write outside the selected staging directory.

## 13. Verified upstream snapshot — 2026-12-25

The following is a dated observation, not a hard-coded availability matrix:

- FrankenPHP release `v1.14.2` was the latest release observed on the upstream release page.
- The release notes identified PHP `8.6.1` in the standalone static and Windows binaries.
- The same release notes identified Docker image builds for PHP `8.2.37`, `8.3.38`, `8.4.29`, `8.5.14` and `8.6.1`.
- Upstream documentation states that latest-release standalone binaries are rebuilt daily; their checksums can therefore change without a new release.
- Docker tags encode FrankenPHP version, PHP version and OS variant. An immutable image digest is required for reproducible identity.

Consequences for the installer:
- PHP 8.5 is not a universal native-binary default based on this snapshot; it is represented in the observed Docker image matrix.
- Windows native binary discovery must not claim PHP 8.5 when the inspected asset embeds PHP 8.6.1.
- The catalog must query upstream metadata at runtime and verify the actual artifact. This snapshot must never become a hard-coded supported-version list.

Upstream references:
- [FrankenPHP releases](https://github.com/php/frankenphp/releases)
- [Standalone binary and attestation guidance](https://frankenphp.dev/docs/production/)
- [Docker image tags and supported PHP variants](https://frankenphp.dev/docs/docker/)
- [Static and mostly-static build characteristics](https://frankenphp.dev/docs/static/)

## 14. Current provider implementation boundary

The `GitHubReleaseDistributionCatalog` queries the official latest-release endpoint, filters native assets by detected OS and CPU architecture, and reads GitHub's `digest` field when it contains a valid SHA-256 value.

The `DistributionAcquisitionService` adds a separate staging operation:
- acquisition is refused when the candidate has no official SHA-256 digest;
- the initial URL must use the official `github.com` host;
- redirects are limited and the final host must belong to the GitHub release asset hosts allowlisted by the service;
- downloads are streamed to a unique temporary file, with a 512 MiB limit;
- the locally computed SHA-256 must match the release API digest;
- only then is the temporary file atomically promoted to a content-addressed staging artifact;
- failed or mismatched downloads are removed.

The checksum check establishes consistency with the digest returned by GitHub's release API. The separate `GitHubAttestationVerifier` verifies signed SLSA provenance, constrains the signer workflow by platform and checks that its subject references the exact staged artifact digest.

`FrankenPhpRuntimeInspector` inspects direct native executables and Windows executables extracted through `WindowsDistributionExtractor`. It records the actual embedded PHP version and extensions. The Windows extraction is tied to the attested ZIP digest and produces a per-file digest manifest.

`RuntimeInstallationService` performs the explicit file installation after inspection:
- accepts only a `RuntimeInspection` marked `ATTESTATION_VERIFIED`;
- checks the executable digest again and, for Windows, checks every extracted file against the attested extraction manifest;
- copies the complete Windows runtime directory (executable and DLLs), or the native executable on Linux/macOS, into an application-selected runtime root;
- uses a unique temporary directory and same-volume rename for promotion;
- derives a deterministic destination from the artifact/executable identity and refuses symlink targets, unexpected files or modified existing installations;
- is idempotent when the existing destination exactly matches the expected manifest;
- sets the executable bit for native Unix binaries and verifies copied digests before promotion.

The service does not register the installed runtime, modify `PATH`, alter Caddy configuration or manage OS services. The caller must re-inspect the installed executable and then register that installed path. A failure during copying removes the temporary directory and leaves existing runtime installations unchanged.

`RuntimeInstallationWorkflow` now chains the explicit installation, a second inspection from the final installed path and registry registration. The post-install inspection checks the complete installed file manifest, executable digest, OS/architecture, FrankenPHP version and exact PHP profile (version, version ID, ZTS, SAPI and extensions) against the pre-install inspection. Only the resulting inspection, whose executable path is the installed path, is passed to `RuntimeRegistryService`.

The provider currently examines the latest release only, not historical releases or Docker manifests. PHPUnit and actual Windows/Debian execution have not yet been run in this development step. Runtime file installation is implemented as an explicit service, but end-to-end installation, post-install inspection and registry integration remain to be completed.
