# Runtime Target and Service Instance Resolution

**Status:** architecture contract for the next implementation increment  
**Scope:** FrankenPHP Admin  
**Related contracts:** [Site Model V3](SITE_MODEL_V3.md), [PHP Runtime Management](PHP_RUNTIME_MANAGEMENT.md)

## 1. Purpose

Site Model V3 declares which FrankenPHP runtime a VirtualHost requires. A verified runtime distribution proves that an executable exists and that its build metadata was inspected. It does not prove that a process is running, that a network endpoint belongs to that executable, or that Caddy can safely route traffic to it.

The administration pipeline must therefore keep three distinct objects:

| Object | Meaning | Authority |
|---|---|---|
| Runtime Distribution | Verified FrankenPHP deliverable and immutable build metadata. | Distribution inspection and attestation |
| Runtime Target | Site-level logical reference to a compatible registered Runtime Distribution. | Site Model V3 |
| Service Instance | One observed execution instance of a Runtime Target, with an explicit network endpoint. It may host several Sites. | Service-instance inventory and observation adapter |

A Runtime Target is not a process, port, service unit, or Caddy upstream. A Service Instance is not a Site and must not be created implicitly for each Site.

## 2. Identity and relationships

- A Runtime Target resolves to exactly one registered Runtime Distribution.
- A Service Instance executes exactly one Runtime Target in this first lifecycle increment.
- A Service Instance may serve multiple Sites and VirtualHosts that reference that Runtime Target.
- Several Service Instances may execute the same Runtime Target when an explicit load-balancing contract is later introduced. Until then, resolution must reject ambiguity rather than select one arbitrarily.
- Runtime Distribution identity is immutable and content-derived. Runtime Target and Service Instance IDs are stable application identifiers.

The `runtime_targets[].reference` field must use a documented, versioned reference format. It must not be interpreted as a filesystem path, executable name, service name, or arbitrary URI.

## 3. Desired and observed state

Desired configuration and observed inventory are separate data:

- Desired: Site Model V3, Runtime Target selection, requested service configuration.
- Observed: whether a Service Instance exists, whether its process is reachable, the runtime identity it reports, and its actual TCP endpoint.
- Operational: whether Caddy has accepted and loaded a generated configuration.

No observation may silently rewrite a desired Site declaration. Missing, stale, contradictory, or unverified observations fail closed.

The first Service Instance state vocabulary is:

- `unknown`: no trustworthy observation is available;
- `stopped`: the observation adapter confirms that the instance is not running;
- `starting`: startup has been observed but readiness has not;
- `running`: process identity and readiness have both been verified;
- `degraded`: the instance exists but fails a required health or identity check.

A configured endpoint alone is never sufficient to mark an instance `running`.

## 4. Runtime Target resolution contract

The resolver must:

1. Validate the Site Model V3 document with the domain validator.
2. Resolve each Runtime Target reference to exactly one Runtime Distribution in the local runtime registry.
3. Verify that the selected distribution remains registered and its executable still matches the recorded digest.
4. Find exactly one Service Instance for the Runtime Target.
5. Require observed state `running`.
6. Verify the Service Instance's reported Runtime Target identity against the requested target.
7. Verify readiness through the platform-neutral observation contract.
8. Return only the explicitly observed TCP upstream associated with that Service Instance.

The resolver must reject unknown references, duplicate matches, stopped/starting/degraded instances, stale observations, identity mismatches, malformed endpoints, and endpoints that have not passed readiness verification. It must never derive a port from a Site ID, Runtime Target ID, installation path, or default convention.

The resolver returns a typed resolution result; it does not start, stop, restart, or otherwise mutate a service.

## 5. Service Instance inventory

The inventory is installation-local and independent of the Site registry and Runtime Distribution registry.

A record must include at least:

- schema version and stable Service Instance ID;
- Runtime Target reference and registered Runtime Distribution ID;
- platform adapter kind;
- observed lifecycle state;
- explicit bind address and port;
- process or container identity evidence, where supported;
- observation timestamp and readiness result;
- a list of diagnostic conditions without secrets.

The registry must use the same defensive persistence rules as the Runtime Distribution registry: schema validation, file locking, private temporary writes, atomic replacement, and fail-closed handling of corrupt or unsupported data.

No password, private key, bearer token, or other secret may be stored in this inventory.

## 6. Platform observation boundary

The platform adapter may inspect a process, container, or service through platform-specific mechanisms. The domain contract must not contain `systemd`, Windows Service Control Manager, shell commands, or OS-specific executable paths.

During the current implementation phase, adapters are read-only. They may inspect existing services and processes but must not install, register, configure, enable, disable, start, stop, restart, or reload OS services.

An observed TCP listener must be tied to the expected Runtime Target using verifiable process identity or an application-level readiness response that reports a stable runtime fingerprint. A successful TCP connection to an arbitrary process is not proof of runtime identity.

## 7. Caddy integration gate

`SiteConfigurationBuilder::buildSiteModelV3()` may receive upstreams only from the Runtime Target resolver. Callers must not pass hand-built or guessed upstream maps from controller input, Site declarations, or environment defaults.

`CaddyConfigurationManager` must not switch from the legacy registry until all of the following are true:

- Site Model V3 documents are loaded and domain-validated;
- every VirtualHost Runtime Target resolves unambiguously;
- every referenced Service Instance is observed `running` and ready;
- every endpoint is identity-verified and syntactically valid;
- all TLS references are resolved;
- generated Caddy configuration passes the actual FrankenPHP/Caddy validator;
- candidate writing and activation remain separate operations;
- failure leaves the currently active configuration unchanged.

A missing or invalid runtime resolution must prevent candidate promotion. The V3 builder itself remains deterministic and side-effect free.

## 8. First implementation increment

The next implementation must be limited to:

1. a typed Service Instance model and versioned inventory schema;
2. a read-only registry with atomic persistence and strict validation;
3. a platform-neutral observation interface;
4. a resolver that joins Site Model V3 Runtime Targets, verified Runtime Distributions, and observed Service Instances;
5. unit/contract tests for ambiguity, stale observations, digest mismatch, identity mismatch, malformed endpoints, and unavailable instances.

It must not start or stop services, activate Caddy configuration, alter hosted Site data, or remove the legacy pipeline. The V3 builder is wired into the administration pipeline only in a later increment after the resolver and end-to-end tests are proven.

## 9. Acceptance criteria

- Runtime Distribution, Runtime Target, and Service Instance remain distinct concepts in code and persistence.
- A Service Instance can be shared by multiple Sites without duplicating its identity.
- No upstream is inferred or fabricated.
- Only a uniquely resolved, identity-verified, ready Service Instance can produce an upstream.
- Observation and desired configuration remain distinct.
- All registry operations are cross-platform and fail closed.
- The current phase performs no OS service mutation.
- Legacy Site administration remains operational until an explicit, tested migration.
