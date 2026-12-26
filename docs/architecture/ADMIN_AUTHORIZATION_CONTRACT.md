# Contrat d'authentification et d'autorisation administrateur

## Statut

Document de cadrage issu de l'audit du commit `0d1f0acb1414cd74fde1c1de6e06511dbdd05701` de la branche `integration/reconcile-multiplatform-maintenance`.

**État actuel : authentification Google et MFA TOTP raccordées, mais ouverture opérationnelle encore conditionnée aux secrets et validations de déploiement.** Le firewall utilise l'authenticator OIDC natif de Symfony 8.2 et un provider DBAL propriétaire. Google authentifie uniquement les comptes administrateurs pré-provisionnés liés par `sub`. Le principal reste `ROLE_ADMIN_PRE_MFA` jusqu'à validation TOTP ou consommation d'un code de récupération. Le dashboard exige toujours `ROLE_ADMIN`.

Le CRUD Site Model V3 demeure fermé tant que les tests HTTP, les permissions fines, les contrôles au niveau des services, l'audit global et les validations HTTPS/proxy n'ont pas été achevés.

## 1. Constat vérifié

L'arbre Git du commit audité ne contient ni configuration `security.yaml`, ni authenticator, provider d'utilisateurs, entité utilisateur, voter ou contrôleur de connexion.

Le manifeste Composer ne déclare pas `symfony/security-bundle`. La dépendance `symfony/security-csrf` est présente et la protection CSRF est activée.

Les contrôleurs observés exposent actuellement :

| Route | Méthode | Contrôle constaté |
|---|---|---|
| `/` | GET | Aucun contrôle d'identité visible |
| `/sites/{id}/fragment` | GET | Aucun contrôle d'identité visible |
| `/sites/{id}/state` | POST | Jeton CSRF uniquement |

Le contrôleur de transition peut placer des opérations de changement d'état dans Messenger. Le jeton CSRF protège contre certaines requêtes inter-sites forgées dans le contexte d'une session ; il ne prouve pas l'identité de l'appelant et ne lui attribue aucun droit.

Les handlers Messenger exécutent les opérations reçues. Ils ne constituent pas une frontière d'authentification HTTP et ne doivent pas être exposés comme telles.

Une branche distante nommée `feat/admin-auth-google-email-mfa` existe, mais son commit actuel (`46d01fe7d7672f0cb73066de546233b8e650a1f1`) ne contient pas de socle d'authentification dans son arbre Git. Son nom ne constitue donc pas une preuve d'implémentation.

## 2. Règle de sécurité immédiate

Tant qu'un authenticator et une politique d'autorisation globale ne sont pas déployés et vérifiés :

- ne pas exposer FrankenPHP Admin à un réseau non maîtrisé ;
- ne pas ajouter de routes HTTP de création, modification ou suppression de Site V3 ;
- ne pas considérer CSRF, HTMX, un nom de route non documenté ou un reverse proxy comme une autorisation ;
- ne pas considérer une adresse IP ou un réseau privé comme une identité administrateur ;
- ne pas déplacer les opérations privilégiées vers Messenger pour contourner l'absence de contrôle d'accès.

Un contrôle d'accès réseau externe peut constituer une défense complémentaire, mais ne remplace pas l'autorisation applicative.

## 3. Contrat cible

### 3.1 Identité et authentification

Le système doit fournir un principal authentifié, stable et non ambigu, avec au minimum :

- un identifiant interne immuable ;
- un état de compte (actif, suspendu, désactivé) ;
- une ou plusieurs méthodes d'authentification vérifiées ;
- une date d'authentification et, si applicable, une date de dernière validation MFA ;
- des rôles attribués côté serveur, jamais déduits d'un champ de formulaire ou d'une donnée fournie par le navigateur.

Les parcours Google et e-mail sont des fournisseurs d'identité ou des facteurs d'accès, pas des rôles. Une adresse e-mail ne donne aucun privilège tant qu'elle n'a pas été vérifiée et explicitement autorisée par la politique d'administration.

Toute session d'administration doit satisfaire la politique MFA retenue. Les parcours de récupération doivent être conçus comme des opérations sensibles, journalisées et protégées contre l'énumération de comptes.

La décision entre liste d'autorisation initiale, invitation et gestion multi-administrateurs doit être explicitée avant l'implémentation du provider d'utilisateurs. Aucun compte par défaut ou secret universel ne doit être livré.

### 3.2 Autorisation

Les contrôles doivent être appliqués côté serveur, par défaut en refus :

- les routes d'administration exigent un principal authentifié ;
- les opérations de lecture exigent un droit de consultation administrateur ;
- les opérations de mutation exigent un droit explicite de gestion des Sites ;
- les opérations affectant les runtimes, les services système, Caddy ou les distributions exigent des permissions distinctes et ne sont pas implicitement accordées par le droit CRUD Site ;
- les Sites protégés restent non supprimables et non démotables, même pour un administrateur CRUD ordinaire ;
- l'accès aux journaux, secrets, chemins locaux et informations d'infrastructure doit être limité au besoin opérationnel.

Les attributs Symfony `#[IsGranted]`, les voters et/ou des services de politique dédiés doivent porter les décisions d'accès. Masquer un bouton dans Twig n'est jamais un contrôle de sécurité.

### 3.3 Matrice minimale des routes

| Surface | Anonyme | Administrateur authentifié |
|---|---:|---:|
| Connexion, callback d'identité, récupération | Selon le parcours | Oui |
| Dashboard et fragments de consultation | Refus | Lecture autorisée |
| CRUD Site V3 | Refus | Permission Site requise |
| Changement disponibilité/maintenance | Refus | Permission d'exploitation requise |
| Installation ou modification de Runtime | Refus | Permission Runtime distincte |
| Journaux et diagnostics sensibles | Refus | Permission de diagnostic requise |

Les routes publiques nécessaires à l'authentification doivent être explicitement limitées à ces parcours. Toute nouvelle route est protégée par défaut.

### 3.4 Session, CSRF et navigateur

- Conserver la protection CSRF pour toute mutation fondée sur une session.
- Régénérer l'identifiant de session après authentification et changement de privilèges.
- Invalider la session à la déconnexion, à la suspension du compte et lors d'une révocation de session.
- Imposer les cookies `Secure` en HTTPS, `HttpOnly` et `SameSite` adapté au parcours d'identité.
- Définir des durées d'inactivité et absolue, ainsi qu'une politique de réauthentification pour les actions sensibles.
- Appliquer une limitation de débit aux tentatives de connexion, MFA et récupération.
- Définir précisément les proxys de confiance ; ne jamais faire confiance à des en-têtes transférés arbitraires.
- Les réponses d'administration et les fragments contenant des données privées restent non cacheables.

### 3.5 Opérations asynchrones et audit

Toute opération privilégiée doit porter un contexte d'audit créé au point d'entrée autorisé :

- identifiant du principal ;
- action et cible Site/Runtime ;
- identifiant d'opération ;
- horodatage ;
- résultat final et motif d'échec non sensible.

Le contexte d'audit est une donnée interne de confiance, pas une preuve d'autorisation autonome. Les messages Messenger doivent être produits par les services applicatifs après décision d'autorisation. Les handlers doivent valider la cohérence de l'opération et ne doivent pas accepter de commande issue d'une entrée utilisateur non contrôlée.

Les secrets, jetons, cookies et codes MFA ne doivent jamais apparaître dans les journaux.

## 4. Séquence d'implémentation obligatoire

1. Ajouter et configurer Symfony Security Bundle, avec une version compatible avec Symfony 8.2.
2. Définir le modèle de principal, le provider et le cycle de vie des comptes.
3. Implémenter les authentificateurs et le parcours MFA retenus, y compris récupération et révocation.
4. Définir les rôles, permissions et voters, avec refus par défaut.
5. Protéger le dashboard, les fragments et les mutations existantes ; ne pas se limiter aux futures routes V3.
6. Ajouter les contrôles d'accès au niveau des services applicatifs qui réalisent les opérations privilégiées.
7. Ajouter journalisation d'audit et limitation de débit.
8. Ajouter des tests HTTP couvrant les cas anonyme, authentifié sans permission, permission insuffisante, session expirée, CSRF invalide et accès autorisé.
9. Vérifier le comportement derrière le proxy réellement supporté et en HTTPS.
10. Seulement après validation, exposer les routes et l'interface CRUD Site Model V3.

## 5. Critères d'acceptation avant CRUD V3 HTTP

- Une requête anonyme ne peut ni consulter le dashboard ou ses fragments, ni déclencher une opération.
- Un utilisateur authentifié sans permission reçoit un refus serveur.
- Les rôles et permissions sont déterminés côté serveur.
- Les mutations restent protégées par CSRF et autorisation.
- Les sessions sont renouvelées après authentification et révoquées correctement.
- Les parcours MFA et récupération ne permettent pas de contourner la politique.
- Les opérations Messenger conservent une trace d'audit de l'initiateur autorisé.
- Les tests couvrent les refus autant que les accès valides.
- Aucun secret ou compte administrateur universel n'est présent dans le dépôt ou la démonstration.

## 6. Hors périmètre de ce contrat

Ce document n'autorise pas la modification d'EZStudio. Il ne modifie pas les règles de protection du registre V3, le cycle de vie des services système, ni le pipeline de déploiement Caddy.

Le CRUD du registre V3 reste un service de persistance interne. Aucune route HTTP de mutation V3 ne doit être créée avant satisfaction des critères d'acceptation ci-dessus.


## 7. État de progression

- [x] Symfony Security Bundle et firewall principal.
- [x] Politique d'accès fail-closed.
- [x] Provider administrateur DBAL basé sur le sujet Google `sub` et les claims vérifiés.
- [x] Authenticator natif `oidc_login` Symfony 8.2, Authorization Code + PKCE, callback et route de démarrage.
- [x] Page de connexion et redirection après OIDC vers l'étape MFA.
- [x] Principal pré-MFA distinct du principal administrateur complet.
- [x] Enrôlement TOTP RFC 6238, secret chiffré libsodium et clé dédiée obligatoire.
- [x] Challenge TOTP et codes de récupération à usage unique.
- [x] Rotation de session après validation MFA et expiration de l'élévation après huit heures.
- [x] Rate limiting DBAL des challenges et des opérations de récupération.
- [x] Journal d'audit DBAL pour le cycle de vie MFA.
- [x] Tests PHPUnit unitaires du principal, du TOTP, de l'anti-rejeu et du rate limiting ajoutés.
- [ ] Génération QR code d'enrôlement.
- [ ] Tests HTTP Symfony de bout en bout et vérification du cookie/session. Le premier harness Kernel HTTP (`tests/Integration/admin_http_security.php`) vérifie les routes publiques, les alias `/login`, les refus anonymes sur dashboard/MFA/logout et la méthode POST de déconnexion. Il passe dans le run [51869706916](https://github.com/philstephibanez-wq/FrankenPHP-Admin/actions/runs/51869706916), 4/4 jobs réussis. Il ne couvre pas encore l'échange OIDC simulé ni l'élévation MFA.
- [ ] Validation HTTP du cycle MFA administrateur : le nouveau harness `tests/Integration/admin_http_mfa_lifecycle.php` prépare un compte administrateur DBAL et un facteur TOTP, injecte une session pré-MFA déjà authentifiée (sans simuler l'échange OIDC externe), puis vérifie le challenge, le refus CSRF, la validation TOTP, la rotation de session, l'élévation et le retour au challenge après expiration. Exécution CI encore à déclencher et à valider.

**Premier passage CI du harness MFA : échec identifié et corrigé.** Le run [51921275284](https://github.com/philstephibanez-wq/FrankenPHP-Admin/actions/runs/51921275284) a échoué sur un namespace incorrect de `PostAuthenticationToken` dans le test (le code applicatif MFA et le harness HTTP précédent ont passé). L'import a été corrigé selon le namespace Symfony 8.2 dans le commit `977e06323fafbe656b4ee62f0480a69eed6a9c43`. Le nouveau HEAD doit être relancé en CI ; aucune validation MFA réussie n'est encore revendiquée.

- [ ] Révocation administrative de sessions et invalidation globale après suspension.
- [ ] Rôles et permissions fines, voters et contrôles au niveau des services.
- [ ] Audit de toutes les opérations privilégiées et propagation de l'initiateur dans Messenger.
- [x] Validation CI du socle Identity Core au commit `754718b` — run [51866689579](https://github.com/philstephibanez-wq/FrankenPHP-Admin/actions/runs/51866689579), 4/4 jobs réussis.
- [x] Validation CI des routes de connexion canoniques `/login` et des redirections de compatibilité au commit `9c02c86` — run [51867134166](https://github.com/philstephibanez-wq/FrankenPHP-Admin/actions/runs/51867134166), 4/4 jobs réussis.
- [x] Validation CI du premier harness HTTP sur le commit `6eac74f` — run [51869706916](https://github.com/philstephibanez-wq/FrankenPHP-Admin/actions/runs/51869706916), 4/4 jobs réussis (dont `Verify administrator HTTP security boundaries`).
- [ ] Validation HTTPS, cookies et proxy de production.
- [ ] Réouverture contrôlée du dashboard puis du CRUD Site V3.

## 8. Implémentation de l'authentification administrateur

Le firewall `main` utilise `oidc_login` natif de Symfony 8.2 avec l'issuer Google, le scope `openid email`, l'identifiant `sub`, PKCE et le callback `/oidc/callback`. La page canonique de connexion est `/login` ; le démarrage OIDC est `/login/oidc/start`. L'ancienne URL `/admin/login` redirige vers `/login` pour compatibilité. Le provider applicatif reçoit les claims OIDC et exige un `email` valide ainsi que `email_verified=true`. Il recherche exclusivement une liaison Google déjà provisionnée et un compte `ADMINISTRATOR` actif dont l'adresse interne est vérifiée.

Le compte administrateur doit être provisionné explicitement dans `fpa_identity_accounts` puis lié au `sub` Google dans `fpa_identity_provider_links`. Aucun compte n'est créé automatiquement et aucune fusion par e-mail n'est réalisée.

Après OIDC, le principal porte `ROLE_ADMIN_PRE_MFA`. La hiérarchie permet à `ROLE_ADMIN` de conserver l'accès aux écrans MFA, mais ne permet pas l'inverse. Les routes `/admin/mfa/*` sont accessibles au principal pré-MFA ; toutes les autres routes applicatives exigent `ROLE_ADMIN`.

L'enrôlement crée un secret de 160 bits, conservé chiffré avec libsodium secretbox. La variable `ADMIN_MFA_ENCRYPTION_KEY` doit contenir le Base64 d'une clé aléatoire de 32 octets. L'absence de clé bloque l'enrôlement. La validation TOTP suit RFC 6238, utilise une fenêtre temporelle limitée et empêche le rejeu d'un pas déjà accepté. Dix codes de récupération de 128 bits sont générés, hachés et affichés une seule fois après l'enrôlement. Leur consommation est atomique.

Une validation TOTP ou un code de récupération entraîne la rotation de l'identifiant de session et la création d'un principal `ROLE_ADMIN`. L'élévation est limitée à huit heures et disparaît au rafraîchissement du principal si le facteur n'est plus actif.

Le rate limiter DBAL est indexé par un HMAC de la portée et du sujet ; les identifiants bruts ne sont pas stockés dans la table. Le journal d'audit n'accepte qu'une liste blanche de métadonnées et n'enregistre ni secret, ni code, ni jeton.

### Configuration requise par environnement

- `GOOGLE_OIDC_CLIENT_ID`
- `GOOGLE_OIDC_CLIENT_SECRET`
- `ADMIN_MFA_ENCRYPTION_KEY`
- `APP_SECRET`

Ces valeurs doivent être distinctes entre `frankenphp-admin_dev` et `frankenphp-admin_prod`, conservées hors Git et protégées par les permissions du système de fichiers. L'URI de redirection Google à enregistrer est l'URL HTTPS publique terminant par `/oidc/callback`.

Génération locale d'une clé MFA :

```bash
php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
```

Le QR code, les tests HTTP, la révocation de sessions et les permissions fines ne sont pas encore livrés. Le dashboard et le CRUD Site V3 ne doivent pas être considérés comme prêts à l'exposition réseau.


### Provisionnement initial du compte administrateur

Aucun compte administrateur par défaut n'est créé. Après initialisation du schéma, un opérateur doit provisionner explicitement le compte et la liaison Google depuis la CLI :

```bash
php bin/console app:identity:setup
php bin/console app:identity:provision-administrator \
  --email="admin@example.com" \
  --google-sub="GOOGLE_SUB_IMMUABLE" \
  --display-name="Administrateur"
```

Le provisionnement est transactionnel, idempotent pour le même sujet Google et journalisé. Il ne fusionne jamais un compte sur la seule base de l'adresse e-mail. Une liaison existante vers un compte différent ou non autorisé provoque un refus.
