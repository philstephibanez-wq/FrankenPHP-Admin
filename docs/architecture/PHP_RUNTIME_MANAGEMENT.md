# PHP Runtime and FrankenPHP Service Management

**Status:** proposed capability contract  
**Scope:** FrankenPHP Admin  
**Initial implementation:** read-only discovery and inventory  
**Related contract:** [Site Model V2](SITE_MODEL_V2.md)

## 1. Purpose

FrankenPHP Admin may manage PHP execution environments and the lifecycle of the FrankenPHP service hosting Sites and Components.

The capability covers:
- PHP runtime discovery and version inventory;
- runtime assignment to Sites and Components;
- PHP extension inventory and configuration;
- controlled activation and deactivation of runtime configurations;
- FrankenPHP service status and lifecycle operations;
- later, provider-specific installation, upgrade, removal and binary rebuild operations.

The first implementation is read-only. It must not change packages, binaries, configuration files, services, processes or site declarations.

## 2. Domain model

| Entity | Responsibility |
|---|---|
| Runtime | An observed PHP execution environment that can be inspected independently. |
| Runtime Target | A declared execution target referenced by a Site or Component. |
| Runtime Profile | A desired PHP version, extension set and PHP configuration for a target. |
| Extension | A PHP extension with availability, load state and version when reported. |
| Runtime Configuration | Effective PHP settings and their provenance. |
| FrankenPHP Service | A managed service instance, such as a systemd unit, container or Windows service. |
| Service Provider | An adapter for observing and controlling a service on a specific platform. |
| Runtime Provider | An adapter for discovering and inspecting PHP runtimes. |

A Runtime Target is declarative. A Runtime is observed. A Runtime Profile describes desired settings. None of these declarations proves that a configuration is applied or active.

A Site may reference several Runtime Targets. Components may share a target when the association is explicit. MONO/MULTI does not imply a number of PHP versions, binaries, processes or services.

## 3. Relationship with Site Model V2

The runtime_targets collection remains the link from Sites and Components to execution targets.

A Runtime Target should identify:
- a stable identifier;
- a runtime family, initially frankenphp;
- a provider-specific reference;
- an optional requested PHP version and build profile;
- an optional Runtime Profile;
- the intended Site or Component associations.

Observed runtime inventory is stored separately from desired declarations. Missing or mismatched runtimes are discrepancies; discovery must not rewrite desired configuration.

The service model is separate from the site model. Several Sites may depend on one FrankenPHP Service. Stopping or restarting that service can therefore affect every dependent Site and Component.

## 4. Runtime and PHP characteristics

Where available, discovery records:
- runtime provider and installation reference;
- PHP version and SAPI;
- PHP API and extension build identifiers;
- thread-safety and debug build characteristics;
- architecture and operating-system details;
- loaded php.ini and scanned INI files;
- loaded, available and unavailable extensions;
- extension versions and compatibility information;
- effective PHP configuration values and their source;
- discovery timestamp and provider diagnostics.

Unavailable information is unknown or unsupported. It must not be inferred from the PHP version alone.

CLI inspection is not proof of the extensions or configuration loaded by the FrankenPHP web SAPI.

## 5. Extension states and activation

The inventory distinguishes:

| State | Meaning |
|---|---|
| loaded | The extension is loaded by the inspected runtime and SAPI. |
| available | Present or installable according to the provider, but not loaded. |
| missing | A requested extension is absent. |
| incompatible | The provider can establish a build or ABI mismatch. |
| unknown | The state cannot be established. |
| error | Inspection failed. |

Activation and deactivation depend on the build model:

- With a compatible dynamically loadable extension, activation may consist of changing the appropriate INI configuration and reloading or restarting the affected FrankenPHP process.
- With a fully static FrankenPHP binary, extensions cannot be loaded dynamically. The binary must be rebuilt with the selected extensions, validated and replaced through a controlled deployment.
- A mostly static or shared-library build may support dynamic extensions, subject to PHP build, ZTS, ABI and SAPI compatibility.

The interface must show the operation required for the selected runtime. It must never offer a misleading enable/disable switch when a rebuild is required.

## 6. PHP configuration and Runtime Profiles

A Runtime Profile describes the desired PHP environment:
- PHP version and build characteristics;
- required and optional extensions;
- PHP INI settings;
- applicable Site or Component targets.

Settings may include memory_limit, max_execution_time, max_input_time, upload_max_filesize, post_max_size, max_file_uploads, OPcache and error reporting.

Desired settings and effective observed settings remain separate. The system reports drift rather than silently changing declarations.

Configuration discovery is read-only initially. Secrets and sensitive values are redacted. Arbitrary environment variables and file contents must not be exposed.

## 7. FrankenPHP service lifecycle

FrankenPHP Admin may manage a service through a platform-specific Service Provider. Supported operations can include:

| Operation | Meaning |
|---|---|
| Inspect | Read service state, identity and provider details. |
| Start | Start a stopped service. |
| Stop | Stop a running service. |
| Restart | Stop and start the service. |
| Enable at boot | Configure automatic startup where the platform supports it. |
| Disable at boot | Remove automatic startup where the platform supports it. |
| Reload configuration | Apply a supported graceful configuration reload without a full service restart. |

These operations are distinct:
- Enable at boot does not mean the service is currently running.
- Start does not mean the service is configured to start at boot.
- Reload is not equivalent to restart.
- A successful service-manager command is not proof that FrankenPHP is healthy.

The provider must report unsupported operations explicitly. For example, a Windows service may not support service reload even when the FrankenPHP executable supports a configuration reload command.

### 7.1 Dependency and impact control

Before stopping, restarting or disabling a service, the application must:
1. identify all Sites, VirtualHosts, Components and Runtime Targets dependent on the service;
2. display the expected impact;
3. reject the operation when protected resources or policy constraints prohibit it;
4. require explicit confirmation for disruptive operations;
5. journal the request and its actor;
6. execute through a narrowly scoped provider;
7. inspect the service and dependent endpoints after execution;
8. report observed results, including partial failure.

A service restart must not be treated as a per-site action when several Sites share that service.

### 7.2 Service states

The service lifecycle must distinguish desired state, operation state and observed state.

| Dimension | Values | Meaning |
|---|---|---|
| Desired | running, stopped, enabled_at_boot, disabled_at_boot | Requested service configuration. |
| Operation | pending, running, succeeded, failed | Lifecycle of the operation. |
| Observed | running, stopped, starting, stopping, unknown, error | State reported by the provider and health checks. |

The implementation may model boot policy separately from current runtime state. A command accepted by systemd, a container engine or a Windows service wrapper is not sufficient evidence of a successful transition.

## 8. Provider architecture

Use interfaces rather than shell commands in controllers or domain services.

Proposed contracts:
- RuntimeProviderInterface: identifies and discovers runtimes.
- RuntimeInspectorInterface: inspects one runtime.
- ExtensionInspectorInterface: inspects extensions for one runtime and SAPI.
- PhpConfigurationInspectorInterface: reports effective configuration and provenance.
- ServiceProviderInterface: inspects and controls one service instance.
- RuntimeInventoryRepositoryInterface: stores timestamped discovery snapshots.
- OperationJournalInterface: records service and runtime operations.

Initial provider families may include:
- Linux host installations and systemd;
- Docker or OCI containers;
- Windows services;
- FrankenPHP static or mostly static binaries.

Provider capabilities must be explicit. A provider that can inspect a runtime is not necessarily able to install packages, edit configuration, reload a service or rebuild a binary.

All executable paths and service identifiers must come from trusted server-side configuration or validated inventory, never directly from web request input. Commands use fixed executable paths and argument arrays, not shell concatenation.

## 9. Security and operational constraints

- Discovery is read-only and uses least privilege.
- Service control is exposed only through allow-listed provider operations.
- No arbitrary command, path, unit name or executable is accepted from a web request.
- Operations have bounded timeouts and output limits.
- Service and runtime identity are validated before execution.
- Sensitive configuration values are redacted.
- Provider errors and partial results remain visible.
- Every mutation has an operation identifier, actor, target, request, timestamps and outcome.
- State is independently verified after execution.
- Disruptive actions require dependency analysis and explicit confirmation.
- The live site registry, backups and EZStudio installation remain outside the scope of discovery and architecture work.

## 10. User interface

The future administration interface may provide:
1. Runtime inventory grouped by provider and PHP version.
2. Runtime details including SAPI and build characteristics.
3. Extension inventory distinguishing loaded from available extensions.
4. PHP configuration inspection with provenance and redaction.
5. Runtime Profile assignment to Sites and Components.
6. FrankenPHP service status and boot policy.
7. Start, stop, restart and reload actions when supported.
8. An impact preview listing dependent Sites and Components before disruptive operations.
9. Operation history and observed verification results.

The first UI increment exposes inventory and details only. Mutation controls are introduced only after provider contracts, authorization, dependency checks, audit and verification tests are complete.

## 11. Implementation sequence

1. Read-only runtime and service discovery.
2. Normalized DTOs, provider contracts and timestamped inventory.
3. Runtime Target association and desired-versus-observed comparison.
4. Extension and PHP configuration inspection.
5. Service status and boot-policy inspection.
6. Service lifecycle operations with dependency analysis, audit and verification.
7. Runtime Profile activation for providers supporting dynamic configuration.
8. Static binary rebuild and replacement workflows, separately reviewed.
9. Provider-specific installation, upgrade and removal workflows.
10. Platform compatibility and packaging tests.

Each phase requires focused tests. Discovery must not be coupled to installation or mutation.

## 12. Initial acceptance criteria

- Discovery does not modify packages, runtime files, configuration, services, processes, Caddy or site declarations.
- Runtime and service inventories distinguish desired declarations from observed state.
- PHP version, SAPI and build characteristics are reported when available.
- Extension states distinguish loaded, available, missing, incompatible, unknown and error.
- CLI results are not misrepresented as web-runtime results.
- Service status and boot policy are distinct.
- Unsupported operations are reported, not simulated.
- Sensitive values are redacted.
- Provider failures and partial results remain visible.
- Tests use fixtures or isolated environments and do not inspect or alter the protected EZStudio installation.

## 13. Explicit non-goals

This proposal does not authorize:
- installing, removing or upgrading PHP versions;
- installing, removing or enabling extensions;
- editing PHP configuration files;
- compiling or replacing FrankenPHP binaries;
- starting, stopping, enabling, disabling, reloading or restarting live services;
- changing live Site declarations or deployment state;
- changing EZStudio in any way.
