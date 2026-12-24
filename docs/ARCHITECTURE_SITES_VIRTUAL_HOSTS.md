# Target architecture: sites and virtual hosts

**Status:** proposed implementation baseline  
**Scope:** FrankenPHP Admin  
**Implementation stack:** PHP 8.4+, Symfony 8.2, Twig, jQuery and Bootstrap 5  
**Related contract:** [Site maintenance contract](CONTRAT_GESTION_MAINTENANCE.md)

## 1. Product objective

FrankenPHP Admin manages the lifecycle and runtime configuration of hosted sites through one administration interface. Administrators must be able to create, inspect, edit, enable, disable and remove site definitions without editing generated Caddy configuration by hand.

The interface must remain a conventional Symfony application. Twig renders pages on the server. Bootstrap provides the component system. jQuery handles focused interactions and asynchronous updates. The design must not introduce a single-page application or a second frontend framework.

The integrated demonstration remains a required, independently manageable MONO site in every public distribution.

## 2. Domain model

A site and a virtual host are related but distinct concepts.

- **Site:** the unit of administration, deployment, availability and maintenance. A site declares MONO or MULTI composition.
- **Virtual host:** an HTTP(S) entry point with one or more host names, listener/TLS settings and routing to a site or one of its declared components.
- **Component:** an application or functional component belonging to a MULTI site.
- **Runtime target:** the declared PHP/runtime or process target. It is not inferred from MONO/MULTI.
- **Maintenance policy:** the site-specific mechanism, scope, page reference and verification rules.

A site may expose several virtual hosts. A virtual host must not be assumed to represent an entire site. Multiple virtual hosts may route to the same site or to explicitly declared components.

MONO and MULTI describe functional composition only. They do not imply a number of domains, listeners, ports, processes or runtimes.

## 3. Declarative configuration

The desired configuration is stored independently from generated Caddy configuration. It is versioned, validated and editable through the administration interface.

The initial logical structure is:

```text
/etc/frankenphp-admin/
  sites/
    <site-id>.yaml
  schemas/
    site-v1.schema.json
  generated/
    Caddyfile
  backups/
  registry.yaml
```

The exact paths are platform-specific and must be provided by configuration. Windows and Linux installations must not share runtime paths, secrets or mutable state.

Each site document has an explicit schema version and contains:

- stable site identifier and display name;
- enabled/disabled desired state;
- MONO/MULTI composition and declared components;
- one or more virtual-host declarations;
- runtime and document-root references;
- maintenance adapter, page reference, scope and verification policy;
- protection and dependency metadata.

Illustrative shape only:

```yaml
schema_version: 1
site:
  id: example
  name: Example site
  mode: mono
  enabled: true

virtual_hosts:
  - id: public
    enabled: true
    hostnames:
      - example.test
    listen:
      address: "127.0.0.1"
      port: 8080
    tls:
      mode: off
    target: application

application:
  root: /srv/example/public

maintenance:
  adapter: caddy_error_page
  enabled: false
  page:
    type: file
    path: /srv/example/maintenance/index.html
```

This example is not an installation configuration. Host names, paths, ports, TLS settings and adapter identifiers must be validated against the actual deployment and supported adapters.

## 4. Lifecycle

The administration interface exposes explicit operations:

1. **Create:** validate the identifier and initial declaration, then persist the site as disabled.
2. **Edit:** validate a candidate configuration and show the proposed changes.
3. **Enable:** validate all dependencies, generate a candidate Caddy configuration, run Caddy validation, apply it through the platform adapter and verify the observed result.
4. **Disable:** remove the site's routes from the active generated configuration while retaining its declaration, application files, data and certificates.
5. **Delete:** require the site to be disabled, check references and dependencies, archive the declaration and audit record, then remove the registry entry. Never delete application files, databases, user data or certificates as an implicit side effect.
6. **Rollback:** restore the last known valid generated configuration and reconcile the registry with the observed state.

The administrator must see the difference between desired state, operation state and observed state. An accepted command is not proof that the requested state is active.

The Apache sites-available / sites-enabled model is a UX and lifecycle reference. The implementation uses a platform-neutral registry and generated Caddy configuration; it does not emulate Apache commands or rely on symbolic links.

## 5. Configuration pipeline

All changes follow one pipeline:

```text
Admin form
   -> DTO / validation
   -> application use case
   -> declarative registry
   -> configuration generator
   -> candidate validation
   -> platform deployment adapter
   -> observed-state verification
   -> audit journal
```

Controllers must not edit files, invoke shell commands or call Caddy directly. The generator is deterministic and has no deployment side effects. The deployment adapter is the only layer allowed to apply a validated candidate.

A failed validation must not change the active configuration. A failed deployment must trigger rollback. If rollback cannot be verified, the system must report an error state and preserve diagnostic evidence.

## 6. Modular Symfony architecture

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

## 7. User interface

- Symfony controllers and Twig templates render the pages.
- Bootstrap 5 provides layout, navigation, forms, tables, dialogs, alerts and responsive behavior.
- jQuery is limited to focused actions such as form enhancement, confirmation dialogs, status refresh and operation polling.
- Use progressive enhancement: core navigation and forms remain usable without JavaScript.
- Keep reusable Twig components and page layouts in a coherent UI layer.
- Display validation errors next to fields and operation outcomes as explicit notifications.
- Destructive actions require confirmation and explain what will and will not be deleted.
- Do not add a SPA, React, Vue, Angular, HTMX or another frontend framework.

The current prototype contains hand-written CSS and an HTMX asset. The migration to Bootstrap and jQuery must be deliberate, tested and incremental; do not remove an asset until all its usages have been replaced.

## 8. Security, quality and ISO-aligned controls

The project adopts auditable engineering controls commonly associated with quality and information-security management systems. This statement does not claim certification against any ISO standard.

Minimum controls:

- least privilege for the web process and platform adapters;
- allow-listed operations and validated arguments, never arbitrary shell input;
- secrets stored outside declarative site files and source control;
- CSRF protection and authorization checks for state-changing actions;
- strict validation of identifiers, host names, paths, ports and TLS options;
- immutable operation identifiers and audit events with actor, target, request, outcome and timestamps;
- separation of requested, applied and observed state;
- backups and tested rollback procedures before configuration changes;
- reproducible installation and upgrade procedures;
- automated unit, integration and platform-compatibility tests;
- documented requirements, decisions, risks and operational procedures;
- traceability from requirement to implementation, test and release.

A specific ISO standard and certification scope must be selected before claiming formal conformity.

## 9. Incremental implementation order

1. Establish a testable baseline and record current behavior.
2. Introduce versioned site configuration DTOs, schema validation and registry persistence.
3. Generalize the registry CRUD operations, preserving protected-site rules.
4. Separate site definitions from virtual-host definitions.
5. Implement deterministic Caddy generation and candidate validation.
6. Introduce platform deployment and observed-state adapters.
7. Add lifecycle operations and audit/rollback handling.
8. Build the Bootstrap/Twig administration screens and jQuery interactions.
9. Integrate the demonstration as a required MONO site and verify packaging.
10. Add Linux/Windows compatibility tests and operational documentation.

Each step must be delivered with focused tests. Do not combine a broad UI redesign with changes to deployment semantics in one unreviewable change set.
