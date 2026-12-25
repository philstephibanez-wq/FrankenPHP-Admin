# Site Model V3 Registry

**Status:** opt-in persistence and candidate-generation boundary.  
**Scope:** FrankenPHP Admin.

## Storage

The V3 registry is stored independently at:

`var/sites-v3/registry.json`

Its envelope is versioned independently from the Site document schema:

```json
{
  "version": 1,
  "sites": [],
  "maintenance_states": {}
}
```

- `version` identifies the registry envelope format.
- `sites` contains complete Site Model V3 documents (`schema_version: 3`).
- `maintenance_states` maps Site IDs to desired boolean maintenance states.
- Site IDs are unique across this registry. Runtime Target IDs remain scoped to their Site document.
- Desired maintenance state is kept outside the declarative Site document.
- State is preserved for unchanged Site IDs when the document collection is replaced.
- State for removed Site IDs is discarded.
- Protected Sites cannot be put into maintenance.

The registry exposes atomic `saveDocument()`, `deleteDocument()` and `replaceDocuments()` operations. Single-document create/update does not replace unrelated Sites; delete also removes the deleted Site's desired maintenance state. Protected Sites cannot be deleted, put into maintenance, or demoted by clearing their protection flag. These invariants apply to single-document operations and bulk collection replacement.\n\nThe registry uses shared/exclusive file locks, strict JSON decoding, domain validation, complete writes to a private temporary file, flush/fsync where available, and atomic replacement. A missing registry is treated as an empty V3 registry; malformed or unsupported data fails closed.

## Separation from the legacy registry

The existing `SITES_REGISTRY_PATH` and `SiteRegistryService` remain the legacy path. The V3 registry service never reads, migrates, overwrites, or deletes that file.

No automatic V2-to-V3 migration is performed. Migration remains an explicit operation using the reviewed V2-to-V3 mapper, including explicit document-root mappings and explicit acceptance of legacy maintenance migration.

## Candidate generation

`CaddyConfigurationManager::prepareSiteModelV3()` is an explicit V3-only entry point:

1. It reads all V3 documents and desired maintenance states.
2. It resolves every referenced Runtime Target through the Service Instance observer contract.
3. It scopes runtime upstream keys by Site ID because Runtime Target IDs are only unique within one Site document.
4. It generates `candidate-v3.Caddyfile` as a separate candidate.

This operation **does not validate the candidate with Caddy/FrankenPHP and does not apply or reload it**. Its result explicitly reports `validated: false`, `applied: false` and `validation_required: true`. The legacy `prepare()` method remains unchanged.

## Current limitations

- The V3 registry is an explicit service boundary; existing dashboard CRUD and Messenger operations still use the legacy registry.
- The registry now supports single-document create/update/delete at the service boundary. There is not yet a dashboard CRUD workflow or an authenticated import/edit/delete interface for V3 documents.
- Caddy/FrankenPHP validation must be supplied by a platform-aware validator before V3 candidate generation can be considered operationally ready.
- Site availability (ON/OFF) is not yet represented in the V3 candidate builder. This integration currently carries desired maintenance state only.
- TLS `provided` remains rejected until a certificate resolver exists.
- No service lifecycle operation, firewall change, Caddy reload or Site deployment is performed.

