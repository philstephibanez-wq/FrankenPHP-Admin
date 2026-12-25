# Platform Abstraction — Linux and Windows

**Status:** implementation baseline under review  
**Scope:** local FrankenPHP Admin installation only  
**Related:** [Cross-platform installation](../INSTALLATION_MULTIPLATEFORME.md), [Runtime management](PHP_RUNTIME_MANAGEMENT.md)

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
- Callers must handle process startup failures and timeouts explicitly.
- Secrets must not be placed in command arguments or diagnostic output.

## 5. Review findings from the local prototype

The 26 Platform source and test files in the local audit archive pass PHP syntax validation.

The following points remain before treating this layer as production-ready:
- Windows behavior has only unit-level simulated coverage; no real Windows execution has been performed.
- systemd behavior has only unit-level simulated coverage; no real service inspection has been run as part of this audit.
- `ProcessRunner` currently relies on Symfony Process timeout behavior; timeout exceptions need an explicit application-level mapping and tests.
- `PlatformDetector` identifies Windows SCM from the OS family; actual `sc.exe` availability is established later by executable resolution.
- `ExecutableResolver` deliberately excludes `.bat` and `.cmd`; this limitation must be surfaced in installer diagnostics.
- The process result contract and platform adapters are not yet wired to installer workflows.

## 6. Acceptance criteria

- The same application code runs on supported Linux and Windows versions.
- Platform detection is deterministic and covered by tests.
- All process execution goes through the process abstraction.
- Timeouts and process-start errors are represented without uncaught infrastructure exceptions.
- Service inspection performs no mutation.
- Windows and Linux integration tests run in their native environments.
- Platform-local data paths are independent and never derived from another OS installation.
