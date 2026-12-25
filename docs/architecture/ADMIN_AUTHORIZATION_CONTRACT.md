# Contrat d'authentification et d'autorisation administrateur

## Statut

Document de cadrage issu de l'audit du commit `0d1f0acb1414cd74fde1c1de6e06511dbdd05701` de la branche `integration/reconcile-multiplatform-maintenance`.

**État actuel : accès administrateur fermé par défaut.** Symfony Security Bundle et un firewall principal sont désormais déclarés. La règle `access_control` n'autorise publiquement que le handshake OIDC personnel Google et sa déconnexion CSRF ; toutes les autres routes exigent `ROLE_ADMIN`. Aucun authenticator ni principal administrateur n'étant encore implémenté, aucune session ne peut actuellement satisfaire ce rôle. Le dashboard est donc volontairement inaccessible jusqu'à l'achèvement de l'authentification administrateur.

Ce document définit les conditions préalables à l'ouverture du CRUD Site Model V3. La politique de refus par défaut est en place ; le principal, l'authenticator, les permissions fines, les contrôles au niveau des services, l'audit et la MFA restent à implémenter.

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

- [x] Symfony Security Bundle activé dans le Kernel.
- [x] Firewall principal lazy.
- [x] Whitelist publique limitée aux routes OIDC personnelles Google et à la déconnexion protégée par CSRF.
- [x] Toutes les autres routes protégées par `ROLE_ADMIN`.
- [x] Test de contrat de la politique de refus par défaut.
- [ ] Principal administrateur DBAL et provider Symfony.
- [ ] Authenticator Google OIDC administrateur.
- [ ] Étape MFA obligatoire et récupération.
- [ ] Permissions fines, voters et contrôles au niveau des services.
- [ ] Audit, limitation de débit et tests HTTP.
- [ ] Réouverture contrôlée du dashboard après validation.

## 8. Principal administrateur et socle MFA TOTP

Le provider DBAL `AdministratorUserProvider` résout exclusivement un sujet Google déjà lié à un compte interne de type `ADMINISTRATOR`, actif, dont l'adresse interne et l'adresse retournée par Google sont vérifiées. Il ne provisionne aucun compte et ne recherche jamais par adresse e-mail.

Le principal produit par ce provider porte uniquement `ROLE_ADMIN_PRE_MFA`. Une authentification Google ne donne donc pas accès au dashboard et ne satisfait pas `ROLE_ADMIN`. L'élévation devra être effectuée par le parcours MFA après validation du facteur.

Le service `AdministratorMfaService` et la commande `app:identity:setup` fournissent le socle DBAL TOTP :
- secret aléatoire Base32 de 160 bits ;
- chiffrement authentifié avec libsodium secretbox ;
- clé dédiée obligatoire `ADMIN_MFA_ENCRYPTION_KEY`, Base64 de 32 octets aléatoires, fournie hors dépôt ;
- activation uniquement après validation d'un premier code RFC 6238 ;
- fenêtre de validation limitée à un pas avant/après et anti-rejeu par persistance du dernier pas accepté ;
- dix codes de récupération aléatoires, hachés avec `password_hash`, affichables une seule fois et consommés atomiquement ;
- la régénération supprime les anciens codes.

L'absence ou l'invalidité de la clé de chiffrement bloque l'enrôlement. Aucun secret de secours n'est utilisé.

**Non encore réalisé :** contrôleurs et vues d'enrôlement/challenge, authenticator OIDC administrateur Symfony, élévation du token après MFA, limitation de débit et audit des événements MFA, tests HTTP de bout en bout. Le firewall demeure volontairement fermé.
