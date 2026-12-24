# Schema and Domain Validation Rules

**Status:** proposed validation contract  
**Scope:** Site Model V2 and Runtime Profile V1  
**Related schemas:** [Site V2](../../schemas/site-v2.schema.json), [Runtime Profile V1](../../schemas/runtime-profile-v1.schema.json)

## 1. Validation layers

Validation is split into distinct layers. A JSON Schema success is not proof that a declaration can be deployed.

1. Parsing: reject malformed JSON or YAML and duplicate mapping keys.
2. Schema validation: validate types, required fields, enumerations, formats and local structural constraints.
3. Domain validation: validate references, uniqueness across collections, MONO/MULTI rules and cross-field invariants.
4. Environment preflight: inspect filesystem paths, runtime availability, TLS material, service capabilities and network reachability.
5. Deployment validation: validate generated candidate configuration without applying it.

Each layer returns structured violations with a stable code, JSON Pointer, message and severity. A later layer must not run when an earlier layer has blocking errors.

## 2. Site Model V2 domain invariants

The JSON Schema defines local object structure. The application must additionally enforce:

- Site, VirtualHost, Component and Runtime Target identifiers are unique within their respective collections.
- A MONO Site has no Components.
- A MULTI Site has at least two Components.
- Every VirtualHost target resolves to a declared Runtime Target or Component according to target type.
- Every Component Runtime Target reference resolves to a declared Runtime Target.
- Every Runtime Target referenced by a VirtualHost or Component exists.
- Hostname/listener combinations do not create conflicting bindings unless an explicit supported sharing rule exists.
- HTTPS requires an explicit TLS mode and the corresponding certificate/provider requirements.
- HTTP does not accept a TLS mode that enables HTTPS on the same declaration.
- HTTP maintenance requires an endpoint and authentication declaration.
- Bearer and Basic authentication require a secret reference. Secret values are never accepted in the declaration.
- Component-scoped maintenance must reference declared Components.
- The selected aggregation policy must be explicit for MULTI maintenance.
- Protected-site restrictions are enforced by application use cases, not only by schema or UI validation.

The schema cannot establish filesystem existence, service availability, extension compatibility, secret resolution or network reachability. Those are environment preflight checks.

## 3. Runtime Profile V1 domain invariants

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
- A disruptive operation identifies all dependent Sites, VirtualHosts, Components and Runtime Targets.
- Protected-resource and authorization policies are checked before execution.
- Stop, restart and disable operations require explicit confirmation.
- Operation state and observed service state are stored separately.
- A successful provider command is followed by independent service and dependent-endpoint checks.
- Partial failures remain visible and are never reported as full success.

## 5. Minimum test matrix

### Site Model V2 schema and domain tests

| Case | Expected result |
|---|---|
| Valid MONO Site with one Runtime Target | Accept |
| Valid MULTI Site with two Components | Accept |
| Missing schema version | Reject |
| Unknown top-level or nested property | Reject |
| Duplicate identifiers in one collection | Reject |
| MONO Site with Components | Reject |
| MULTI Site with fewer than two Components | Reject |
| VirtualHost references an unknown Runtime Target | Reject |
| VirtualHost references an unknown Component | Reject |
| Component references an unknown Runtime Target | Reject |
| Invalid port or scheme | Reject |
| HTTPS without TLS declaration | Reject |
| HTTP with an HTTPS TLS mode | Reject |
| HTTP maintenance without endpoint | Reject |
| Bearer authentication without secret reference | Reject |
| Clear-text secret field | Reject |
| Duplicate hostname/listener binding | Reject unless explicit sharing is supported |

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
- Tests must never read or modify the live site registry, its backups, Caddy configuration or EZStudio installation.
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
