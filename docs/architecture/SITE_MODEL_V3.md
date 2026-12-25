# Site Model V3 — Site-centric architecture contract

**Status:** target domain contract for implementation.  
**Scope:** FrankenPHP Admin.

## 1. Core rule

A **Site is the single business and lifecycle unit** managed by FrankenPHP Admin. The model does not classify Sites as `MONO` or `MULTI` and does not introduce a business entity named Component or sub-application.

A Site may have any number of domain names, VirtualHosts, listeners, addresses, ports, FrankenPHP runtime targets, runtime distributions, service dependencies and deployment endpoints. These cardinalities are independent. None determines the identity or type of a Site.

## 2. Domain model

| Entity | Responsibility |
|---|---|
| Site | Business identity, lifecycle, availability and protection boundary. |
| VirtualHost | Network entry point: hostnames, scheme, bind address, port, TLS and runtime target. |
| Runtime Target | A Site-associated FrankenPHP execution target. |
| FrankenPHP Distribution | An installable or installed FrankenPHP build, including its embedded PHP version and build characteristics. |
| Service Instance | An OS/container service that may host one or several Sites. |
| Maintenance Contract | The mandatory HTTP presentation contract implemented by each hosted Site. |

A Service Instance is not owned by a single Site by assumption. Several Sites may share one service. A Site may depend on several runtime targets or service instances.

## 3. Declarative Site document

A Site document contains `schema_version`, Site identity/name/protection, `virtual_hosts`, `runtime_targets` and a mandatory `maintenance` declaration. It does not contain `mode`, `components`, component-level maintenance or component aggregation. Unknown fields are rejected.

Each VirtualHost declares an absolute native `document_root` (Unix path, Windows drive path or UNC path) and routes directly to a Runtime Target declared by the Site document. The document root owns the static maintenance page at `.well-known/frankenphp-admin/maintenance.html`; it is never inferred from a Runtime Target reference. Runtime Target identifiers and VirtualHost identifiers are unique within that document.

## 4. Runtime ownership

FrankenPHP Admin manages FrankenPHP distributions as the only source of managed PHP runtimes. It does not inventory, install, upgrade, configure or assign system PHP installations as application runtimes.

A FrankenPHP distribution may be delivered through a supported native binary, container image or explicitly supported custom build. Availability is platform- and architecture-specific and must be discovered from verified distribution metadata. The installer must not advertise a PHP version until a compatible FrankenPHP distribution is confirmed for the current platform.

A standard FrankenPHP binary embeds one PHP build. Different PHP versions therefore require distinct compatible FrankenPHP distributions/builds; the application must not claim per-site PHP switching within one binary unless a provider explicitly proves that capability.

Composer remains an independent dependency-management tool. It must run with a PHP interpreter satisfying the target project's platform requirements. That Composer interpreter is not automatically a managed Site runtime.

## 5. Maintenance contract

Every Site and every VirtualHost must expose the same presentation endpoint:

`/.well-known/frankenphp-admin/maintenance`

The endpoint serves the Site-owned static file `.well-known/frankenphp-admin/maintenance.html` with HTTP 200, HTML content type and `Cache-Control: no-store`. The file must remain available independently of the normal application runtime.

FrankenPHP Admin is the authority for the desired maintenance state. It generates Caddy routing rules for each VirtualHost:
- direct requests to the maintenance endpoint remain accessible;
- HTML navigation requests are temporarily redirected with HTTP 302;
- non-HTML requests and unsafe methods receive HTTP 503 without redirection;
- maintenance responses are not cached;
- disabling maintenance restores normal routing without modifying application code or data.

The endpoint is a presentation resource, not a command API. It does not expose secrets, change maintenance state or require visitor authentication. There is no optional or implicit replacement adapter. A Site that does not implement the contract is not eligible for centrally managed maintenance.

Desired, operation and observed states remain independent:

| Dimension | Values | Meaning |
|---|---|---|
| Desired | `enabled`, `disabled` | State requested for the Site. |
| Operation | `pending`, `running`, `succeeded`, `failed` | Lifecycle of the request. |
| Observed | `enabled`, `disabled`, `unknown`, `error` | State established by independent observation. |

Acceptance of a request is not proof of execution. A successful command is not proof that the Site reached the requested state. Completion requires independent verification. Failed or unavailable observation must never be reported as success.

## 6. Validation invariants

- Site identifiers and names are valid and stable.
- VirtualHost and Runtime Target identifiers are unique within the Site document.
- Every VirtualHost references an existing Runtime Target.
- Hostname/listener bindings are not duplicated.
- Scheme, port, bind address and TLS declarations are structurally valid.
- Every VirtualHost declares an absolute native document root without parent-directory traversal or Caddyfile control characters.
- Runtime target type is supported and its FrankenPHP reference is explicit.
- The maintenance declaration identifies the mandatory contract and fixed endpoint.
- No optional adapter, clear-text credential or legacy aggregation field is accepted.
- Structural validation is separate from environment checks such as file existence, runtime availability, TLS readiness and network reachability.

## 7. V2 compatibility and migration

V2 is a legacy format. Migration to V3 must be explicit and loss-aware:
- remove legacy Site classification and component declarations;
- convert each VirtualHost component target only when the referenced legacy component declares exactly one existing Runtime Target;
- preserve the Site's declared `runtime_targets` collection;
- reject ambiguous component-to-runtime mappings rather than guessing;
- do not silently translate legacy maintenance control adapters, credentials or aggregation settings into the presentation contract;
- require an explicit migration step to install and verify the Site-owned static maintenance page on every VirtualHost;
- require an explicit, reviewed document-root mapping for every VirtualHost because V2 does not define that property.

The resulting V3 document must pass the V3 JSON Schema and domain validator before it is accepted.

## 8. Operational safety

Schema work and tests are non-deploying. They must not edit live Site declarations, Caddy configuration, service state, process state, permissions or application data. Service installation and lifecycle control remain separate capabilities and require their own explicit authorization and tests.

## 9. Implementation sequence

1. Align the V3 JSON Schema, fixture and domain validator with the mandatory maintenance contract and an explicit VirtualHost document root.
2. Update the V2-to-V3 mapper to reject lossy maintenance migrations and test its failure semantics.
3. Add V3 schema and domain validation tests.
4. Refactor runtime-target associations to be Site-scoped.
5. Keep service-instance inventory independent and support shared services.
6. Refactor Caddy generation to use the Site Model V3 and implement the maintenance HTTP contract for every VirtualHost.
7. Add isolated HTTP integration tests for maintenance behavior.
8. Keep the demonstration as a required, independently manageable Site in every public release.
9. Add Linux/Windows compatibility tests and operational documentation.
