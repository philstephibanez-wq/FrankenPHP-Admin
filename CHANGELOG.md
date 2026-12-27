# Changelog — FrankenPHP Admin

Toutes les évolutions notables de ce projet sont documentées ici.
Le format de version suit la convention plateforme adaptée à ce projet :
`v[Majeure].[Mineure].[Fix].F[Indice]` (F = FrankenPHP Admin, Fix « 0 » = début de
release, suffixe `a` = alpha, `rc` = release candidate, vide = stable).
Voir `docs/VERSIONING.md`.

## v0.1.0.F0a2 — 2026-12-27 (alpha)

### feat(ui) — layout façon EZScore : header, panneau gauche, contenu
- **Contexte** : présentation cosmétique demandée, inspirée d'EZScore (header sombre, sidebar, contenu).
- **Modifications** : nouveau header `app-header` (logo + version, recherche, badges env/session, langue, utilisateur) dans `templates/base.html.twig` ; jetons de charte documentés dans `docs/architecture/BRANDING_ASSETS.md` ; `APP_VERSION` env pour le badge de version ; header masqué sur la page de login.
- **Validation** : 155 tests OK, lint Twig OK, rendu vérifié sur le déploiement dev.

## v0.1.0.F0a1 — 2026-12-27 (alpha)

### fix(web) — fonction Twig `asset()` indisponible (HTTP 500 sur `/login`)
- **Contexte** : `templates/base.html.twig` et `templates/security/admin_login.html.twig`
  utilisent `asset()` (logo, favicon), mais aucun package d'assets n'était installé.
  Résultat : `SyntaxError: Unknown function "asset"` et HTTP 500 sur la page de connexion.
- **Modifications** : ajout de `symfony/asset` (v8.2.2) via Composer ; recettes et
  références de config régénérées (`symfony.lock`, `config/reference.php`,
  `config/schema.json`, `config/routes/security.yaml`).
- **Validation** : 155 tests OK ; `GET /login` répond HTTP 200 avec logo et favicon résolus.

### fix(security) — la racine redirigeait directement vers Google au lieu de la page de login
- **Contexte** : l'authentificateur `oidc_login` servait de point d'entrée du pare-feu ;
  toute URL protégée (ex. `/`) produisait une 302 directe vers `accounts.google.com`.
- **Modifications** : ajout de `App\Security\LoginEntryPoint` et de
  `entry_point: App\Security\LoginEntryPoint` dans `config/packages/security.yaml`.
- **Validation** : `/` → 302 vers `/login` ; `/login` → HTTP 200.

### feat(config) — domaine du cookie de session configurable (changement d'URL sans impact)
- **Contexte** : sur la plateforme EZStudio, un changement d'URL cassait les sessions à cause
  d'un domaine de cookie figé. Règle retenue : aucune valeur codée en dur.
- **Modifications** : `cookie_domain` piloté par la variable d'env `SESSION_COOKIE_DOMAIN`
  (vide par défaut = cookie host-only qui suit l'URL courante) ; paramètre
  `session_cookie_domain_empty` ajouté ; `.env.example` documenté.
- **Validation** : `Set-Cookie` émis sans attribut `Domain` ; 155 tests OK.

### docs(release) — gouvernance de version
- Ajout de `VERSION` (version courante du produit) et de `docs/VERSIONING.md`
  (convention adaptée de la plateforme EZStudio).
