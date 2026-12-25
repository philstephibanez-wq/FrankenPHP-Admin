# Target architecture: Sites and VirtualHosts

**Status:** implementation baseline  
**Scope:** FrankenPHP Admin  
**Implementation stack:** PHP 8.4+, Symfony 8.2.

## 1. Product objective

FrankenPHP Admin manages hosted Sites, their VirtualHosts, FrankenPHP runtime targets and lifecycle operations through one administration interface. It must remain independent of the applications it hosts.

The integrated demonstration is a required, independently manageable Site in every public distribution. It must remain executable and include its own resources, configuration and documentation.

## 2. Domain model

A Site is the single business and lifecycle unit administered by FrankenPHP Admin.

- **Site:** identity, protection, desired availability and maintenance state.
- **VirtualHost:** HTTP(S) entry point with hostnames, listener, TLS settings and a runtime target.
- **Runtime Target:** a Site-associated FrankenPHP execution target.
- **Service Instance:** an operating-system or container service that may host multiple Sites.
- **Maintenance Contract:** the mandatory HTTP presentation contract implemented by each hosted Site.

The model does not classify Sites as MONO or MULTI and does not introduce a Component or sub-application entity. Domain names, VirtualHosts, listeners and runtime targets are technical properties, not Site types.

## 3. Declarative configuration

Desired configuration is stored independently from generated Caddy configuration. It is versioned, validated and editable through the administration interface.

The Site Model V3 document contains:
- stable Site identifier, name and protection flag;
- one or more VirtualHosts;
- explicit FrankenPHP runtime targets;
- the mandatory maintenance presentation contract.

Every VirtualHost declares its own absolute native `document_root` (Unix, Windows drive or UNC) and routes directly to a Runtime Target declared by the same Site document. The document root owns the static maintenance file and is never inferred from a runtime reference. Runtime target IDs are resolved to validated TCP upstreams by an infrastructure adapter; the configuration builder does not start or discover runtimes. Unknown properties and unresolved references are rejected.

Linux and Windows installations use platform-specific paths and adapters. They must not share runtime paths, secrets or mutable state.

## 4. Lifecycle

The administration interface exposes explicit operations:

1. **Create:** validate the identifier and initial declaration, then persist the Site in a safe inactive state.
2. **Edit:** validate a candidate configuration and show the proposed changes.
3. **Enable:** validate dependencies, generate a candidate Caddy configuration, validate it, apply it through the platform adapter and verify the observed result.
4. **Disable:** remove the Site's routes from the active generated configuration while retaining its declaration, application files, data and certificates.
5. **Delete:** require the Site to be inactive, check references and dependencies, archive the declaration and audit record, then remove the registry entry. Never delete application files, databases, user data or certificates as an implicit side effect.
6. **Rollback:** restore the last known valid generated configuration and reconcile the registry with the observed state.

The administrator must see the difference between desired state, operation state and observed state. An accepted command is not proof that the requested state is active.

## 5. Maintenance contract

Each Site and each of its VirtualHosts exposes:

`/.well-known/frankenphp-admin/maintenance`

The endpoint serves the Site-owned static file `.well-known/frankenphp-admin/maintenance.html`. The page must remain available when the normal application runtime is unavailable.

When maintenance is enabled, Caddy must preserve direct access to the endpoint, redirect HTML navigation requests with HTTP 302, and return HTTP 503 without redirection for non-HTML requests and unsafe methods. Responses must not be cached. Disabling maintenance restores normal routing without modifying application code or data.

The endpoint is a presentation resource, not a command API. It does not expose secrets, change maintenance state or require visitor authentication. There is no optional `none` mode or generic administration-page fallback.

## 6. Configuration pipeline

All changes follow one pipeline:

```text
Admin form
   -> DTO / validation
   -> application use case
   -> declarative Site registry
   -> configuration generator
   -> candidate validation
   -> platform deployment adapter
   -> observed-state verification
   -> audit journal
```

Controllers must not edit files, invoke shell commands or call Caddy directly. The generator is deterministic and has no deployment side effects. The deployment adapter is the only layer allowed to apply a validated candidate.

A failed validation must not change the active configuration. A failed deployment must trigger rollback. If rollback cannot be verified, the system must report an error state and preserve diagnostic evidence.

## 7. Modular Symfony architecture

Organize code by business capability, keeping HTTP delivery, application use cases, domain rules and infrastructure adapters separate.

```text
src/
  Shared/
  Site/
    Domain/
    Application/
    Infrastructure/
    UI/Http/
  VirtualHost/
    Domain/
    Application/
    Infrastructure/
    UI/Http/
  Maintenance/
    Domain/
    Application/
    Infrastructure/
    UI/Http/
  Configuration/
    Domain/
    Application/
    Infrastructure/
  Operation/
    Domain/
    Application/
    Infrastructure/
    UI/Http/
  Platform/
    Contract/
    Linux/
    Windows/
```

This is a target organization, not a request for a wholesale file move. Existing code must be migrated incrementally behind tests. Avoid generic service classes that accumulate unrelated responsibilities. Depend on interfaces at platform boundaries and use Symfony autowiring/autoconfiguration.

## 8. User interface

- Symfony controllers and Twig templates render the pages.
- Bootstrap 5 provides layout, navigation, forms, tables, dialogs, alerts and responsive behavior.
- JavaScript is limited to focused actions such as form enhancement, confirmation dialogs, status refresh and operation polling.
- Use progressive enhancement: core navigation and forms remain usable without JavaScript.
- Keep reusable Twig components and page layouts in a coherent UI layer.
- Display validation errors next to fields and operation outcomes as explicit notifications.
- Destructive actions require confirmation and explain what will and will not be deleted.
- Do not introduce a single-page application or a second frontend framework.

The current prototype contains hand-written CSS and an HTMX asset. Any frontend migration must be deliberate, tested and incremental; do not remove an asset until all its usages have been replaced.

## 9. Security and operational controls

- least privilege for the web process and platform adapters;
- allow-listed operations and validated arguments, never arbitrary shell input;
- secrets stored outside declarative Site files and source control;
- CSRF protection and authorization checks for state-changing actions;
- strict validation of identifiers, hostnames, paths, ports and TLS options;
- immutable operation identifiers and audit events with actor, target, request, outcome and timestamps;
- separation of requested, applied and observed state;
- backups and tested rollback procedures before configuration changes;
- reproducible installation and upgrade procedures;
- automated unit, integration and platform-compatibility tests;
- traceability from requirement to implementation, test and release.

This document does not claim certification against any ISO standard.

## 10. Incremental implementation order

1. Establish a testable baseline and record current behavior.
2. Align Site Model V3 schema, validation and migration behavior.
3. Generalize Site registry operations while preserving protection rules.
4. Separate Site definitions from VirtualHost definitions.
5. Implement deterministic Caddy generation and candidate validation.
6. Implement the mandatory maintenance HTTP contract for every VirtualHost.
7. Introduce platform deployment and observed-state adapters.
8. Add lifecycle operations and audit/rollback handling.
9. Keep the executable demonstration in the public package and test it independently.
10. Add Linux/Windows compatibility tests and operational documentation.

Each step must be delivered with focused tests. Do not combine a broad UI redesign with changes to deployment semantics in one unreviewable change set.

## 11. Explicit non-goals

This architecture does not authorize:
- modifying live Site registries or their backups;
- changing file permissions or service accounts;
- applying or reloading production Caddy configuration;
- changing production services, processes, ports or deployment;
- modifying hosted application code or data;
- removing or weakening the mandatory demonstration application.
