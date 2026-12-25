# FrankenPHP Runtime and Service Management

**Status:** target capability contract  
**Scope:** FrankenPHP Admin  
**Initial implementation:** platform discovery, distribution verification, runtime inspection and local registry foundation  
**Related contract:** [Site Model V3](SITE_MODEL_V3.md)

## 1. Runtime ownership

FrankenPHP distributions are the sole source of PHP runtimes managed by FrankenPHP Admin.

The application does not manage system PHP installations, historical PHP packages, or arbitrary PHP interpreters as Site runtimes. The PHP executable used independently by Composer is a tooling prerequisite, not a managed Site runtime.

A FrankenPHP distribution embeds a PHP build. A PHP version is selectable only when a compatible FrankenPHP distribution is verified for the current operating system and architecture. The installer must discover supported versions from distribution metadata; it must not advertise a hard-coded list or infer availability from the presence of a PHP package.

Distinct PHP versions require distinct compatible FrankenPHP distributions/builds unless a provider explicitly demonstrates another supported arrangement. A standard FrankenPHP binary must not be represented as dynamically switching embedded PHP versions per Site.

## 2. Distribution providers

The provider boundary may support these distribution forms when verified for the target platform:

- native FrankenPHP binaries;
- official or explicitly supported container images;
- explicitly supported custom FrankenPHP builds.

A provider must report its source, version, platform/architecture compatibility, embedded PHP version, build profile, thread-safety mode, checksums/signatures where available, and supported capabilities.

A provider that can discover a distribution is not necessarily able to install, upgrade, remove, configure or rebuild it. Capabilities must be explicit. No third-party package repository may be added automatically, and an existing installation must never be replaced without an explicit operation and backup/rollback plan.

## 3. Runtime concepts

| Concept | Responsibility |
|---|---|
| FrankenPHP Distribution | A versioned deliverable or installed FrankenPHP build. |
| Runtime Instance | An observed installation/build with a concrete path or image reference. |
| Runtime Target | A Site declaration referring to a managed FrankenPHP runtime instance. |
| Runtime Profile | Desired PHP version/build characteristics, required and optional extensions, and INI settings. |
| Service Instance | An OS/container service that may host multiple Sites and runtime targets. |

Desired declarations and observed inventory remain separate. Discovery must never rewrite Site declarations.

## 4. First-install runtime selection

The initial installation flow must make PHP runtime selection an explicit step.

1. Detect operating system and architecture.
2. Query verified FrankenPHP distribution metadata for that platform.
3. Present only PHP versions for which a compatible distribution is actually available.
4. Propose PHP 8.5 as the default only if the provider confirms a compatible distribution.
5. Allow selection of one or more available versions.
6. Install the selected distributions without replacing unrelated existing versions.
7. Verify the actual embedded PHP version, architecture, build profile, thread-safety mode and extension inventory.
8. Register each verified runtime instance in the installation-local runtime registry.
9. Make registered instances available for Site assignment.

The user may select several PHP versions. The same runtime instance may be assigned to several Sites. Runtime assignment must reference an installed and verified FrankenPHP distribution, not a system PHP package.

## 5. Composer

Composer is an independent prerequisite/tool. It must execute using a PHP interpreter that satisfies the target project's Composer platform requirements. The installer must detect Composer and verify its usable PHP environment, but must not register that interpreter as a Site runtime or silently replace it.

## 6. Extensions and PHP configuration

For each FrankenPHP runtime instance, discovery may report:
- loaded extensions for the inspected SAPI;
- available extensions and their compatibility;
- PHP API, extension build identifiers and ABI details;
- PHP configuration files and effective settings;
- build profile and thread-safety characteristics.

CLI inspection is not proof of the extensions or configuration loaded by the FrankenPHP web SAPI. Unknown or unobservable values remain unknown.

Static builds may require a new FrankenPHP build to add extensions. Dynamic activation is allowed only when the exact build supports it. The interface must not offer a misleading enable/disable control when a rebuild is required.

## 6.1 Verified runtime registry

The first registry implementation stores observed native FrankenPHP runtime instances in `var/runtime-registry/runtimes.json` relative to the application installation. Each Windows and Linux/WSL installation therefore has its own independent registry.

Registration accepts only a `RuntimeInspection` result and re-hashes the executable immediately before writing. The record contains the candidate ID, distribution kind, FrankenPHP/PHP versions, PHP version ID, ZTS/SAPI, OS/architecture, executable path, source artifact digest, executable digest, attestation state, extension inventory and registration timestamp.

The registry uses schema version 1, an exclusive file lock for writes, a shared lock for reads, a private temporary file and atomic rename. Re-registering the same verified identity is idempotent. An identity collision with different metadata or an unsupported/corrupt registry schema fails closed; existing registry content is not overwritten.

This implementation registers inspected native distributions only. Container image instances, runtime removal, upgrades, rollback and Site assignment workflows remain outside the current increment. The registry does not install or modify OS services.

On Windows, native ZIP extraction requires PHP `ext-zip`. The prerequisite installer must verify this extension before offering the native Windows distribution path.

## 7. Service boundary and safety

A Service Instance is independent from a Site. Several Sites may share one service. Before any future disruptive service operation, the application must identify all dependent Sites, show the impact, enforce protected-resource rules, request explicit confirmation, journal the operation and verify the resulting state.

**Current phase is strictly read-only for OS services.** No systemd unit or Windows service may be installed, modified, enabled, disabled, started, stopped, restarted or reloaded during discovery, installation bootstrap or the current implementation phase. Service managers may inspect state only.

No installer may make service changes as a side effect of installing application prerequisites or FrankenPHP distributions.

## 8. Security requirements

- Discovery uses least privilege.
- Executables and paths come from trusted configuration or validated inventory.
- Commands use argument arrays, never shell concatenation.
- Operations have bounded timeouts and output limits.
- Secrets are redacted and never stored in clear text in Site declarations or runtime registries.
- Provider errors and partial results remain visible.
- Installation and mutation are explicit, separately authorized workflows.

## 9. Acceptance criteria

- Only verified FrankenPHP distributions appear as managed PHP runtimes.
- Available PHP versions are discovered per OS/architecture, not hard-coded.
- Multiple selected PHP versions can coexist as distinct FrankenPHP distributions.
- Actual embedded PHP version and build characteristics are verified after installation.
- Runtime instances are registered and can be assigned to Sites.
- Composer remains independent from the managed runtime inventory.
- Shared service dependencies are represented without assuming one service per Site.
- Current service inspection is read-only and performs no service mutation.
