# Schema and Domain Validation Rules

**Status:** proposed validation contract  
**Scope:** Site Model V3 and Runtime Profile V1  
**Related schemas:** [Site V3](../../schemas/site-v3.schema.json), [Runtime Profile V1](../../schemas/runtime-profile-v1.schema.json)

## 1. Validation layers

Validation is split into distinct layers. A JSON Schema success is not proof that a declaration can be deployed.

1. Parsing: reject malformed JSON or YAML and duplicate mapping keys.
2. Schema validation: validate types, required fields, enumerations, formats and local structural constraints.
3. Domain validation: validate references, uniqueness across collections and cross-field invariants.
4. Environment preflight: inspect filesystem paths, runtime availability, TLS material, service capabilities and network reachability.
5. Deployment validation: validate generated candidate configuration without applying it.

Each layer returns structured violations with a stable code, JSON Pointer, message and severity. A later layer must not run when an earlier layer has blocking errors.

## 2. Site Model V3 invariants

In addition to JSON Schema validation:

- Site, VirtualHost and Runtime Target identifiers are valid and unique within their respective collections.
- Every VirtualHost target resolves to a declared Runtime Target.
- Runtime Target types and references are supported and explicit.
- Hostname/listener combinations do not create conflicting bindings unless an explicit supported sharing rule exists.
- Scheme, port, bind address and TLS declarations are internally consistent.
- Every Site declares the mandatory maintenance presentation contract.
- Every VirtualHost exposes the fixed maintenance endpoint and its Site-owned static page.
- Maintenance routing preserves the endpoint, redirects only HTML navigation with HTTP 302, and returns HTTP 503 for non-HTML requests and unsafe methods.
- Clear-text secrets, legacy adapters and component aggregation fields are rejected.
- Protected-Site restrictions are enforced by application use cases, not only by schema or UI validation.

The schema cannot establish filesystem existence, service availability, extension compatibility, secret resolution or network reachability. Those are environment preflight checks.

## 3. Runtime Profile V1 invariants

In addition to schema validation:

- Required and optional extension lists are disjoint.
- Extension identifiers are normalized according to the provider's naming rules.
- A requested extension must be supported by the selected runtime provider and build profile.
- A static binary profile cannot claim that an extension can be activated by editing an INI file.
- A dynamic extension must match the PHP API, architecture, thread-safety mode and runtime SAPI.
- PHP settings are checked against the selected PHP version and provider capabilities.
- The effective configuration is compared with the desired profile after any future apply operation.
- Unknown provider capabilities remain unknown; they are not treated as supported.

The profile is desired configuration. It does not declare that a runtime is installed, that an extension is present, or that a service is running.

## 4. FrankenPHP service operation invariants

Service lifecycle validation is separate from the Runtime Profile schema.

- A service identifier resolves through a trusted provider inventory.
- Web requests cannot supply arbitrary executable paths, unit names, container IDs or command arguments.
- Start, stop, restart, reload and boot-policy operations are distinct capabilities.
- Unsupported operations are rejected before execution.
- A disruptive operation identifies all dependent Sites, VirtualHosts and Runtime Targets.
- Protected-resource and authorization policies are checked before execution.
- Stop, restart and disable operations require explicit confirmation.
- Operation state and observed service state are stored separately.
- A successful provider command is followed by independent service and dependent-endpoint checks.
- Partial failures remain visible and are never reported as full success.

## 5. Minimum test matrix

### Site Model V3 schema and domain tests

| Case | Expected result |
|---|---|
| Valid Site with one or more VirtualHosts, absolute document roots and Runtime Targets | Accept |
| Missing or relative VirtualHost document root | Reject |
| Missing schema version | Reject |
| Unknown top-level or nested property | Reject |
| Duplicate identifiers in one collection | Reject |
| VirtualHost references an unknown Runtime Target | Reject |
| Unsupported Runtime Target type | Reject |
| Duplicate hostname/listener binding | Reject |
| Invalid port or scheme | Reject |
| HTTPS without TLS declaration | Reject |
| HTTP with an HTTPS TLS mode | Reject |
| Missing maintenance contract | Reject |
| Non-standard maintenance endpoint | Reject |
| Legacy adapter, credential or aggregation property | Reject |
| Clear-text secret field | Reject |
| Maintenance endpoint unavailable during preflight | Reject activation or report preflight failure |

### Runtime Profile V1 schema and domain tests

| Case | Expected result |
|---|---|
| Valid PHP profile with required and optional extensions | Accept |
| Missing PHP version | Reject |
| Invalid PHP version format | Reject |
| Duplicate extension in one list | Reject |
| Extension present in both required and optional lists | Reject |
| Unknown configuration key | Reject |
| Invalid INI size value | Reject |
| Negative memory limit | Reject |
| Static build requesting dynamic activation | Reject activation plan |
| ABI or ZTS mismatch | Reject activation plan |
| Provider capability unknown | Report unknown, do not assume support |

### Service provider tests

| Case | Expected result |
|---|---|
| Service inventory returns running | Observed running |
| Service inventory returns stopped | Observed stopped |
| Start command succeeds and health check passes | Operation succeeded |
| Start command succeeds but health check fails | Operation failed or verification error |
| Restart affects several Sites | Impact list includes all dependents |
| Unsupported reload capability | Reject before execution |
| Provider timeout | Operation error, observed state unknown |
| Unauthorized actor | Reject without invoking provider |
| Arbitrary service identifier | Reject without invoking provider |

## 6. Test isolation

- Unit tests use fixed fixtures and fake providers.
- No test invokes systemd, Docker, FrankenPHP, package managers or shell commands on the host.
- Integration tests use isolated containers or disposable service fixtures.
- Tests must never read or modify the live Site registry, its backups, Caddy configuration or hosted application data.
- Tests assert that read-only discovery has no mutation side effects.
- Tests assert that provider failures cannot be converted into successful observed states.

## 7. Implementation gate

Do not implement runtime or service mutation until:
1. the relevant schema and domain invariants are approved;
2. provider capability contracts are defined;
3. authorization and dependency-impact rules are covered by tests;
4. operation journaling and independent state verification are implemented;
5. rollback behavior and failure semantics are documented;
6. platform-specific tests run in isolated environments.
