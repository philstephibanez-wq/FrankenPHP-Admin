# Platform Abstraction — Linux and Windows

**Status:** architecture contract; implementation is partial and must not be presented as complete.  
**Scope:** local platform execution and host operating-system adapters. Network exposure and hosting-provider neutrality are specified separately in [Hosting and Exposure](HOSTING_AND_EXPOSURE.md).  
**Related:** [Cross-platform installation](../INSTALLATION_MULTIPLATEFORME.md), [Runtime management](PHP_RUNTIME_MANAGEMENT.md), [Hosting and Exposure](HOSTING_AND_EXPOSURE.md)

FrankenPHP Admin is intended to run on Windows and Linux. Its web interface is accessed through a standards-based browser and is independent of the client operating system. Local-only and public exposure are deployment choices, not separate product editions.

## 1. Responsibility boundary

The Platform layer describes and inspects the operating system on which this FrankenPHP Admin installation is running. It does not describe the operating system of a remote host managed by the application.

The application has one shared domain and application core. OS-specific behavior belongs behind platform adapters. Windows and Debian/WSL installations have independent local configuration, registries, logs and runtime inventories.

## 2. Initial contracts

The local prototype contains these contracts:

- `PlatformDetector`: operating system, CPU architecture, PHP executable, directory separator and detected service manager.
- `PlatformInfo`: immutable result of platform detection.
- `ExecutableResolver`: resolves executable paths from PATH or an explicit path.
- `ProcessExecutorInterface` / `ProcessRunner`: executes argument arrays through Symfony Process and returns a structured result.
- `ApplicationPathResolver`: resolves application-relative paths and rejects traversal and ambiguous Windows-relative paths.
- `ServiceManagerInterface`: read-only service inspection boundary.
- `SystemdServiceManager`: reads unit state and startup mode using `systemctl show` and `systemctl is-enabled`.
- `WindowsServiceManager`: reads service state and startup type using `sc.exe query` and `sc.exe qc`.
- `FrankenPhpConfigurationValidator`: validates a candidate Caddyfile using FrankenPHP's validation command.

## 3. Strict read-only phase

The current phase permits inspection only. Platform adapters must not install, edit, enable, disable, start, stop, restart or reload OS services. They must not modify Caddy configuration, processes, permissions or system packages.

The current service adapters use inspection verbs only:
- systemd: `show`, `is-enabled`;
- Windows SCM: `query`, `qc`.

Any future mutation capability must be a separate interface, separately authorized, journaled and tested. It must not be added to the read-only interface.

## 4. Process execution requirements

- Commands are passed as argument arrays; no shell command concatenation.
- Executable resolution is explicit and testable.
- Timeouts are bounded.
- Exit code, stdout and stderr are returned separately.
- Process timeouts are mapped to `ProcessResult::timedOut`; a timed-out process is never considered successful.
- Secrets must not be placed in command arguments or diagnostic output.

## 5. Application path resolution

`ApplicationPathResolver` is now injected into `SiteRegistryService`, `OperationJournalService`, `SiteDeploymentService` and `CaddyConfigurationManager`.

- Relative application paths are anchored at the application project directory.
- Absolute Unix paths, Windows drive paths and UNC paths are preserved.
- Traversal outside the application directory and ambiguous Windows-relative paths are rejected.
- The legacy Caddy preparation path delegates executable discovery and configuration validation to `FrankenPhpConfigurationValidator`; it no longer assumes `/usr/bin/frankenphp`.

This wiring does not make every legacy operation cross-platform. In particular, the demo-specific `SiteDeploymentService` still invokes Linux `sudo` and `/usr/local/lib/frankenphp-admin/apply-demo`. That deployment adapter remains Linux-specific and must be separated before claiming Windows deployment support.

The standalone `application_path_resolution.php` contract runs in both Linux and Windows CI jobs. On Windows, its project root uses a native drive path. It covers relative POSIX paths, relative Windows separators, absolute Unix paths, Windows drive paths, UNC paths and rejected traversal/ambiguous inputs.

## 6. Review findings from the local prototype

The 26 Platform source and test files from the local audit archive have been published on this branch. PHP syntax validation passed for all 26 files in the audit environment.

The following points remain before treating this layer as production-ready:
- The application path contract and read-only runtime observer contract execute on `windows-latest`. `WindowsServiceManager` still uses simulated `sc.exe` responses in its unit tests; no real Windows service has been inspected or modified.
- systemd behavior has only unit-level simulated coverage; no real service inspection has been run as part of this audit.
- Native Windows FrankenPHP distribution extraction and runtime installation have not yet been executed on a Windows runner.
- `ProcessRunner` maps Symfony Process timeout exceptions to an explicit `timedOut` result. The PHPUnit 12.5.50 suite now runs in CI: 119 tests and 283 assertions passed on PHP 8.4.29.
- `PlatformDetector` identifies Windows SCM from the OS family; actual `sc.exe` availability is established later by executable resolution.
- `ExecutableResolver` deliberately excludes `.bat` and `.cmd`; this limitation must be surfaced in installer diagnostics.
- The process result contract and platform adapters are not yet wired to installer workflows.

## 7. Acceptance criteria

- The same application code runs on supported Linux and Windows versions.
- Platform detection is deterministic and covered by tests.
- All process execution goes through the process abstraction.
- Timeouts and process-start errors are represented without uncaught infrastructure exceptions.
- Service inspection performs no mutation.
- Windows and Linux integration tests run in their native environments.
- Platform-local data paths are independent and never derived from another OS installation.
