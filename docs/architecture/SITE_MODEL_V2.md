# Site Model V2 — Architecture Contract

**Status:** legacy input contract — superseded by [Site Model V3](SITE_MODEL_V3.md). Do not extend V2 for new features.  
**Scope:** FrankenPHP Admin  
**Supersedes:** the illustrative site declaration in the initial virtual-host architecture document where the two differ.  
**Compatibility:** the current JSON registry remains the runtime source during the migration.

## 1. Purpose

Version 2 separates the administrative site, its network entry points, its functional components, its runtime resources and its maintenance policy.

The model is declarative. It describes desired configuration; it is not itself an instruction to deploy, restart a service or modify a live registry.

## 2. Domain entities

| Entity | Responsibility |
|---|---|
| Site | Administrative, lifecycle and availability boundary. |
| VirtualHost | HTTP(S) entry point and routing declaration. |
| Component | Functional part of a Site, relevant to MULTI composition. |
| Runtime Target | Executable or observable technical resource, such as a FrankenPHP app, process, service or HTTP endpoint. |
| Maintenance Policy | Declares how maintenance is requested, observed, scoped and aggregated. |

Identifiers are stable within their owning Site. References between entities must be validated. A reference to an undeclared entity is invalid.

A Site can have several VirtualHosts. A VirtualHost routes to a declared Site target or Component; it is not a synonym for a Site.

A Component can depend on several Runtime Targets. A Runtime Target can be shared by several Components. The model must not impose a one-to-one relationship.

## 3. MONO and MULTI

- MONO represents one principal application managed as one Site.
- MULTI represents multiple functional Components administered as one Site.

MONO/MULTI describes functional composition only. It does not imply a number of domains, VirtualHosts, ports, listeners, runtimes, processes or Runtime Targets.

A MONO Site may expose several VirtualHosts. A MULTI Site may expose one VirtualHost.

For MONO, `components` is an empty collection and the principal application is represented by a Runtime Target. For MULTI, at least two Components are declared. A Component may reference one or more Runtime Targets.

## 4. Version 2 declaration

The following is a conceptual example, not a deployable configuration. The formal JSON Schema will define exact types, required fields, enumerations and conditional constraints.

```yaml
schema_version: 2

site:
  id: demo
  name: Demonstration site
  mode: MONO
  protected: false

virtual_hosts:
  - id: main
    hostnames:
      - demo.local
    scheme: http
    bind: 127.0.0.1
    port: 80
    target:
      type: runtime
      id: application

components: []

runtime_targets:
  - id: application
    type: frankenphp
    reference: demo

maintenance:
  scope: site
  adapter: http
  endpoint:
    base_url: http://127.0.0.1
    status: /admin/maintenance/status
    update: /admin/maintenance
  authentication:
    type: none
  timeout_seconds: 5
  aggregation: all_required
```

A MULTI declaration uses explicit Components and references. For example, EZStudio is one MULTI Site with the Components EZScore, Orchestrator and LAB. These are not three independent Sites.

## 5. Maintenance policy and ownership

FrankenPHP Admin orchestrates maintenance. Each hosted application retains ownership of its maintenance page, stylesheets, scripts, images and other assets.

The Caddy configuration generator must not replace a site's maintenance page with a FrankenPHP Admin generic page. A site may use its own application-level endpoint, a local adapter or another supported adapter.

The adapter contract must support, at minimum:

1. Requesting the desired maintenance state.
2. Reading the observed state independently.
3. Returning the site's maintenance-page reference when available.
4. Reporting unsupported, unknown and error states without converting them into success.

HTTP is a supported adapter, not a mandatory protocol for every Site. Credentials are referenced through an environment variable or secret store. Clear-text secrets must not be stored in YAML or the JSON registry.

For MULTI, a policy may apply to the whole Site or to declared Components. The aggregation rule must be explicit. The default proposed rule is `all_required`: the Site is observed as enabled only when every required Component is observed enabled; it is observed as disabled only when every required Component is observed disabled. Mixed or unverified results remain partial/unknown or error and must never be reported as a successful global transition.

## 6. Independent state dimensions

The implementation must store and expose three independent dimensions:

| Dimension | Values | Meaning |
|---|---|---|
| Desired | `enabled`, `disabled` | State requested by an administrator or policy. |
| Operation | `pending`, `running`, `succeeded`, `failed` | Execution lifecycle of a request. |
| Observed | `enabled`, `disabled`, `unknown`, `error` | State established by an independent observation. |

An accepted request is not proof of execution. A successful command is not proof that the requested state was reached. The operation may be marked succeeded only after the required verification passes.

Operations must have stable identifiers, be journaled, be safe to retry and enforce idempotency. A failed or unavailable observation must not be silently mapped to enabled or disabled.

## 7. Validation invariants

The formal schema and domain validation must enforce:

- Supported schema version and known enum values.
- Unique Site-local IDs for VirtualHosts, Components and Runtime Targets.
- Valid references from VirtualHosts and Components to declared targets.
- Valid MONO/MULTI composition rules.
- Valid hostnames, schemes, bind addresses, ports and target declarations.
- No unsupported or ambiguous maintenance adapter configuration.
- No credentials in clear text.
- Explicit maintenance scope and MULTI aggregation semantics.
- Protected-site rules remain enforced by application use cases, not only by the UI.
- Unknown fields are rejected unless a documented extension mechanism is introduced.

Filesystem existence, runtime availability, TLS readiness and network reachability are environment checks. They must not be confused with structural schema validation.

## 8. EZStudio integration boundary

EZStudio is represented as one MULTI Site with these declared Components:

- EZScore: main application and user back-office.
- Orchestrator: administration and orchestration.
- LAB: administration and analysis laboratory.

FrankenPHP Admin integration remains read-only. This document does not authorize changes to the EZStudio repository, configuration, data, permissions, services, processes, ports or deployment.

## 9. Migration and compatibility

- Keep the current JSON registry operational while V2 is introduced.
- Add a versioned YAML parser and validator before changing deployment behavior.
- Introduce an explicit legacy-to-V2 mapping; do not infer missing semantics silently.
- Preserve the existing protected-site behavior.
- Keep the demonstration as a required, independently manageable MONO Site in every public release.
- Do not modify the live registry, Caddy configuration, service state or filesystem permissions as part of schema development.
- Do not deploy generated Caddy configuration from unit tests.

## 10. Implementation sequence

1. Review and approve this domain contract.
2. Define the formal JSON Schema for V2, including conditional MONO/MULTI constraints.
3. Add schema validation tests using valid and invalid fixtures.
4. Introduce typed configuration objects and a YAML loader.
5. Add a compatibility mapper from the current JSON registry.
6. Define maintenance adapter interfaces and observed-state semantics.
7. Adapt the Caddy generator so it handles VirtualHosts and routing only, without imposing a generic maintenance page.
8. Migrate lifecycle use cases incrementally behind tests.
9. Add integration tests without deploying to the live Caddy instance.
10. Plan a separate, reviewed migration of real site declarations.

## 11. Explicit non-goals

This contract does not authorize:
- modifying the live site registry or its backups;
- changing file permissions or service accounts;
- applying or reloading Caddy configuration;
- changing production services, processes, ports or deployment;
- modifying EZStudio in any way;
- removing or weakening the mandatory demonstration application.
