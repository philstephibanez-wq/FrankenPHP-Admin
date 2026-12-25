# Runtime Service Instance Registry V1

## Scope

The registry records explicit associations between a Site Model V3 Runtime Target and one installed, attestation-verified Runtime Distribution. It does not record process state, network endpoints, credentials, or desired OS service configuration.

File: `var/runtime-registry/service-instances.json`  
Schema: [runtime-service-instances-v1.schema.json](../../schemas/runtime-service-instances-v1.schema.json)

## Separation of responsibilities

- Runtime Distribution Registry: immutable verified executable metadata and SHA-256 digests.
- Site Model V3 Runtime Target: logical target ID and declared reference.
- Service Instance Registry: stable instance ID, Runtime Target ID/reference, Runtime Distribution ID, adapter kind and opaque local locator.
- Runtime Instance Observer: read-only observation of the running process, identity, readiness and actual TCP endpoint.
- Runtime Target Resolver: joins those records and returns an upstream only when every verification succeeds.

A Service Instance is independent of a Site and may be referenced by multiple Sites. The current resolver rejects multiple matching instances for one Runtime Target; load balancing is not inferred.

## Persistence contract

The registry uses schema version 1, a separate lock file, shared/exclusive file locks, a private temporary file, complete writes, flush/fsync where available, and atomic replacement. Corrupt, unsupported, duplicate-ID or malformed records fail closed. Re-registering an identical record is idempotent; reusing an ID with different metadata is rejected.

No secret, process state or endpoint is persisted.

## Observation contract

An observation is transient and must report:

- lifecycle state;
- exact Runtime Target ID and Runtime Distribution ID;
- executable SHA-256 digest;
- actual TCP host and port;
- readiness result;
- observation timestamp.

The resolver accepts only state `running`, readiness true, matching identities and digest, a valid endpoint, and an observation no older than the configured maximum (30 seconds by default). Future timestamps beyond five seconds are rejected.

The default observer is intentionally unavailable and always returns `unknown`. Until a platform-specific read-only adapter is implemented and explicitly configured, resolution fails closed. The existing OS service managers are not used to start, stop, register or mutate services.

## Runtime Target resolution

For each Runtime Target referenced by a VirtualHost, the resolver:

1. validates the full Site Model V3 document with `SiteModelV3DomainValidator`;
2. requires exactly one Service Instance matching both target ID and declared target reference;
3. loads the linked Runtime Distribution from the attested Runtime Registry;
4. re-hashes the installed executable and compares the recorded digest;
5. obtains a fresh observation from the read-only observer;
6. verifies state, readiness, target identity, distribution identity and executable digest;
7. returns the observed TCP endpoint without guessing a host or port.

No Caddy configuration is generated, written, activated or reloaded by this service. The result can be passed to the pure Site Model V3 builder only by a later, explicitly integrated orchestration step.
