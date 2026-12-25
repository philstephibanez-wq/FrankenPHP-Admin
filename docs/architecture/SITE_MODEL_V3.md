# Site Model V3 — Site-centric architecture contract

**Status:** target domain contract for implementation.  
**Supersedes:** the proposed V2 model. V2 remains a legacy input format during migration; it is not the active domain model.  
**Scope:** FrankenPHP Admin.

## 1. Core rule

A **Site is the single business and lifecycle unit** managed by FrankenPHP Admin. The model does not classify Sites as `MONO` or `MULTI` and does not introduce a business entity named Component or sub-application.

A Site may have any number of domain names, VirtualHosts, listeners, addresses, ports, FrankenPHP runtime targets, runtime distributions, service dependencies, deployment endpoints and maintenance settings. These cardinalities are independent. None determines the identity or type of a Site.

## 2. Domain model

| Entity | Responsibility |
|---|---|
| Site | Business identity, lifecycle, availability and protection boundary. |
| VirtualHost | Network entry point: hostnames, scheme, bind address, port, TLS and target. |
| Runtime Target | A Site-associated FrankenPHP execution target. |
| FrankenPHP Distribution | An installable or installed FrankenPHP build, including its embedded PHP version and build characteristics. |
| Service Instance | An OS/container service that may host one or several Sites. |
| Maintenance Policy | Site-level desired state, adapter configuration and independent observation. |

A Service Instance is not owned by a single Site by assumption. Several Sites may share one service. A Site may depend on several runtime targets or service instances.

## 3. Declarative Site document

The formal contract is `schemas/site-v3.schema.json`.

A Site document contains `schema_version`, Site identity/name/protection, `virtual_hosts`, `runtime_targets` and a Site-level `maintenance` policy. It does not contain `mode`, `components`, component-level maintenance or component aggregation. Unknown fields are rejected.

Each VirtualHost routes directly to a Runtime Target declared by the Site document. Runtime Target identifiers and VirtualHost identifiers are unique within that document.

## 4. Runtime ownership

FrankenPHP Admin manages FrankenPHP distributions as the only source of managed PHP runtimes. It does not inventory, install, upgrade, configure or assign system PHP installations as application runtimes.

A FrankenPHP distribution may be delivered through a supported native binary, container image or explicitly supported custom build. Availability is platform- and architecture-specific and must be discovered from verified distribution metadata. The installer must not advertise a PHP version until a compatible FrankenPHP distribution is confirmed for the current platform.

A standard FrankenPHP binary embeds one PHP build. Different PHP versions therefore require distinct compatible FrankenPHP distributions/builds; the application must not claim per-site PHP switching within one binary unless a provider explicitly proves that capability.

Composer remains an independent dependency-management tool. It must run with a PHP interpreter satisfying the target project's platform requirements. That Composer interpreter is not automatically a managed Site runtime.

## 5. Maintenance and state

Maintenance is owned by the Site. The hosted application remains responsible for its maintenance page and assets. FrankenPHP Admin may request and observe the Site maintenance state through a declared adapter, but must not replace the site's page with a generic administration page.

Desired, operation and observed states are independent:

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
- Runtime target type is supported and its FrankenPHP reference is explicit.
- Maintenance is Site-scoped and adapter configuration is internally consistent.
- Secrets are referenced indirectly; clear-text credentials are forbidden.
- Structural validation is separate from environment checks such as file existence, runtime availability, TLS readiness and network reachability.

## 7. V2 compatibility and migration

V2 is a legacy format. Migration to V3 must be explicit and loss-aware:
- remove `site.mode`;
- remove `components`;
- convert each VirtualHost component target only when the referenced Component declares exactly one existing Runtime Target;
- preserve the Site's declared `runtime_targets` collection without component ownership;
- reject a routed Component with zero or multiple runtime references as ambiguous; do not guess a routing target;
- convert maintenance to Site scope;
- remove component aggregation semantics.

The implementation is `App\\Service\\SiteModelV2ToV3Mapper`. It clones the V2 document, rejects ambiguous component-to-runtime mappings rather than guessing, and leaves the original V2 declaration unchanged. The resulting V3 document must still pass the V3 JSON Schema and domain validator before it is accepted.

## 8. Operational safety

Schema work and tests are non-deploying. They must not edit live Site declarations, Caddy configuration, service state, process state, permissions or application data. Service installation and lifecycle control remain separate capabilities and require their own explicit authorization and tests.

## 9. Implementation sequence

1. Adopt V3 as the active Site domain contract.
2. Add V3 fixtures and schema/domain validation tests.
3. Implement an explicit V2-to-V3 mapper with ambiguity rejection.
4. Refactor runtime-target associations to be Site-scoped.
5. Keep service-instance inventory independent and support shared services.
6. Update UI and use cases to operate on Sites, never on a MONO/MULTI classification or Component entity.
7. Introduce installation and mutation workflows only behind separate reviewed contracts.
