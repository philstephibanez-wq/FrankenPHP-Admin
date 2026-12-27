# Règles de versioning & convention de commits — FrankenPHP Admin

Convention inspirée de la plateforme EZStudio (`docs/VERSIONING.md` d'EZStudio),
adaptée à ce dépôt mono-produit.

## 1. Nomenclature des jalons

Format : `v[Majeure].[Mineure].[Fix].F[Indice]`

- `F` = FrankenPHP Admin (site unique de ce dépôt).
- Fix :
  - `0` = début de release (ex. `v0.1.0.F0a1`)
  - `""` (vide) = release stable (ex. `v0.1.0.F`)
- Suffixes de cycle de vie :
  - `a` = alpha / jalon de développement
  - `rc` = release candidate
  - (stable) = version validée, prête pour la production

Le fichier `VERSION` à la racine porte la version courante du produit et doit être
mis à jour à chaque jalon. Les tags Git sont posés sous la forme `vX.Y.Z.F...`.

## 2. Convention de commit obligatoire

```
vX.Y.Z.F[Indice] type(scope): résumé court

- Contexte : précision du besoin ou de la validation en cours.
- Modifications : liste claire des actions techniques réalisées.
- Validation / Prochaine étape : état de la brique ou suite immédiate.
```

Types autorisés : `feat`, `fix`, `refactor`, `docs`, `test`, `ci`, `chore`.

## 3. Changelog

Toute évolution notable est décrite dans `CHANGELOG.md` (évolutions et fix,
datés, avec leur contexte et leur validation).
