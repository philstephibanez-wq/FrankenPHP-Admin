# Changelog — FrankenPHP Admin

Toutes les évolutions notables de ce projet sont documentées ici.
Le format de version suit la convention plateforme adaptée à ce projet :
`v[Majeure].[Mineure].[Fix].F[Indice]` (F = FrankenPHP Admin, Fix « 0 » = début de
release, suffixe `a` = alpha, `rc` = release candidate, vide = stable).
Voir `docs/VERSIONING.md`.

## v0.1.0.F0a9 — 2027-01-02 (alpha)

### test(integration) — réparation des 4 scripts d'intégration HTTP/BDD (workflow signin/signup/MFA à nouveau couvert)
- `admin_http_security.php` / `admin_http_mfa_lifecycle.php` : schéma sqlite mémoire initialisé à chaque boot kernel (`SetupIdentityCommand` + `SetupMailingCommand`), env de test complétés (`MAILER_TRANSPORT`, `MAILER_GMAIL_DSN`), accueil `/` attendu public (200).
- `admin_security_policy.php` : `access_control` attendu à jour (register, verify-email, api, admin/users).
- `identity_database.php` : 4e argument (UserPasswordHasher) du constructeur `ProvisionAdministratorCommand`.
- Résultat : 13/13 scripts `tests/Integration` PASS, 157 tests PHPUnit OK.

### chore(security) — firewall principal en `lazy: true`
- `config/packages/security.yaml` : le firewall `main` démarre la session/le token uniquement si nécessaire.

## v0.1.0.F0a6 — 2026-01-01 (alpha)

### feat(auth) — vérification d'inscription par lien signé + locale choisie (plus de code 6 chiffres pour le signup)
- `EmailVerificationService` : jeton 256 bits hashé (30 min, usage unique), URL absolue avec `locale`, sujet traduit via `TranslatorInterface` ; `EmailVerificationController` (page « vérifiez votre boîte », renvoi, confirmation localisée).
- Formulaire d'inscription : sélecteur des 24 locales UE ; si le compte existe mais non vérifié, on propose de renvoyer le lien au lieu d'une erreur.
- Le code à 6 chiffres reste utilisé pour la MFA uniquement.

### feat(mail) — e-mails transactionnels "pro" + deliverability + relay Gmail (pattern EZStudio)
- Layout e-mail avec logo embarqué (CID), header violet #710782, bouton CTA, preheader, partie texte ; traductions e-mail dans les 24 locales.
- En-têtes `Auto-Submitted`, `X-Auto-Response-Suppress`, `Precedence: transactional` ; `Reply-To` no-reply.
- `mailer.yaml` : transports `main` + `gmail` (`MAILER_GMAIL_DSN`), envoi via `TransportNameStamp` (`MAILER_TRANSPORT`).
- `router.default_uri` = `FRANKENPHP_ADMIN_PUBLIC_URL` pour des liens absolus corrects côté worker/CLI.
- `MAILER_FROM_ADDRESS=no-reply@frankenphp-admin.local` (adresse perso jamais exposée).

### ops — suivi git des .env (sauf secrets)
- `.env` commité (valeurs par défaut portables, aucun secret) ; `.env.local`, `.env.local.php`, `.env.*.local` ignorés.

### fix(ui) — badge version lisible (contraste), badge DEV supprimé, champ « confirmer le mot de passe » supprimé

### ops(dev) — worker messenger réparé (chemin /opt -> /var/www/DEV), var/data.db obsolète supprimé

### Validation
- 157 tests OK (nouveau test lien localisé + usage unique) ; lint Twig/YAML OK ; e2e HTTP : register -> lien -> confirm 200, compte vérifié.

## v0.1.0.F0a5 — 2026-12-28 (alpha)

### feat(api) — API REST v1 (Bearer) + gestion des jetons API
- `ApiTokenAuthenticator` (hash sha256, `ROLE_API`, 401 JSON sur `^/api/` sans jeton), `ApiTokenStore`, contrôleurs `/api/v1/status|sites|users` (status honorant `Accept-Language`), table `fpa_api_tokens`, UI `/admin/api-tokens` + entrée de menu.

### feat(auth) — inscription par code e-mail à 6 chiffres + MFA par code e-mail
- `EmailCodeController` (`/verify-email`), `AdministratorMfaController` réécrit (challenge + renvoi de code), tables `fpa_email_codes`, e-mails transactionnels (Brevo SMTP).

### feat(admin) — module Utilisateurs + internationalisation
- `UserController` (`/admin/users`, rôles, `AccountVoter`), config i18n 24 locales UE (`messages+intl-icu`), traductions des clés de l'UI.

### fix(ui) — badge DEV retiré, œil du mot de passe recentré, champ « confirmer le mot de passe » supprimé (redondant avec l'œil)
- `base.html.twig`, `home/index.html.twig`, `admin_login.html.twig` (CSS `.eye-toggle` ancré haut/bas), `RegisterController`.

### Validation
- 155 tests OK ; lint Twig OK ; `/login` 200 sans champ de confirmation.

## v0.1.0.F0a4 — 2026-12-28 (alpha)

### feat(ui) — charte générale appliquée + entrée mock Services BDD
- Badge version blanc sur rgba(0,0,0,.28) ; nav active contextuelle ; carte login pleine largeur (aucune marge) ; SSO atténués en premier démarrage ; indice 10 caractères ; entrée « Services BDD — À venir » (issue #17).
- Doc : charte générale dans BRANDING_ASSETS.md, section services BDD dans PLATFORM_ABSTRACTION.md + roadmap README.

## v0.1.0.F0a3 — 2026-12-28 (alpha)

### feat(auth) — connexion native e-mail + mot de passe et inscription du premier admin
- **Contexte** : permettre le développement des fonctionnalités sans dépendre des SSO ; premier démarrage = sign-up du premier compte admin.
- **Modifications** : `form_login` (POST `/login`, CSRF, redirect MFA), `AdministratorUser` + `PasswordAuthenticatedUserInterface`, provider double flux (Google OIDC / e-mail+mdp), colonne `password_hash`, `POST /register` (sign-up uniquement si aucun admin actif), option `--password` sur `app:identity:provision-administrator`, route POST dédiée `admin_login_check`.
- **Validation** : 155 tests OK ; test fonctionnel HTTP : `/` 200, `/login` 200, register 302, login 302 → `/admin/mfa/challenge`.

### feat(ui) — layout produit façon EZScore + page d'accueil
- **Contexte** : page d'accueil = présentation du produit (header violet #710782, panneau gauche avec Se connecter/Déconnexion, contenu pleine largeur).
- **Modifications** : `HomeController` (`/` public), dashboard déplacé en `/admin`, header `app-header` (logo, version, recherche, badges, langue FR en SVG, user), icônes SVG (yeux, drapeaux, cartes), login avec formulaire mdp (œil) ou sign-up en premier démarrage, SSO listés « À venir ».
- **Validation** : lint Twig OK, 155 tests OK, rendu vérifié en HTTP sur le déploiement dev.

### feat(ops) — monolog avec log dev remis à 0 à chaque session
- `symfony/monolog-bundle` + `SessionResetStreamHandler` (tronque `var/log/dev.log` à la première écriture de chaque process).

### config — variables d'env documentées
- `.env.example` complété (`SESSION_COOKIE_DOMAIN`, `APP_VERSION`, `FRANKENPHP_ADMIN_API_URL`, `SITES_REGISTRY_PATH`, `CADDY_DEPLOY_PATH`, `MAILER_FROM_*`).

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
