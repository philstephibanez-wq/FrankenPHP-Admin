# Décisions d'authentification administrateur

## Statut

Décisions fonctionnelles validées le 25 décembre 2026. Ce document fixe le contrat de conception du chantier suivi par l'issue [#11](https://github.com/philstephibanez-wq/FrankenPHP-Admin/issues/11).

**État vérifié au HEAD `a5d1634` (26 décembre 2026) : le parcours administrateur Google OIDC et MFA TOTP est implémenté dans la branche. La CI [run 51865689826](https://github.com/philstephibanez-wq/FrankenPHP-Admin/actions/runs/51865689826), exécutée sur ce HEAD, est verte (4/4 jobs). Cette CI valide les contrats automatisés présents, mais ne remplace pas les tests HTTP de bout en bout ni une revue de sécurité.** Les tests HTTP, les permissions fines, les contrôles au niveau des services, la révocation des sessions, l'audit global et la validation HTTPS/proxy restent à réaliser. Le CRUD HTTP Site V3 demeure fermé et l'application ne doit pas être exposée à un réseau non maîtrisé.

## Décisions retenues

| Sujet | Décision |
|---|---|
| Fournisseur d'identité | Google OpenID Connect (OIDC), Authorization Code Flow |
| Identifiant externe | Claim OIDC `sub`, jamais l'adresse e-mail |
| E-mail | Adresse Google vérifiée (`email_verified = true`), attribut de contact et d'autorisation initiale |
| Provisionnement | Liste d'autorisation explicite côté serveur ; aucune inscription publique ni attribution automatique de rôle |
| MFA | TOTP obligatoire pour toute session d'administration |
| Application TOTP | Application compatible RFC 6238, gratuite et hors ligne (Aegis, Google Authenticator ou équivalent) |
| Récupération | Codes de récupération aléatoires, à usage unique, stockés sous forme hachée |
| SMS | Facultatif et absent par défaut ; intégration uniquement si un fournisseur est réellement gratuit, sans frais cachés, sans quota payant obligatoire et sans dépendance qui bloque l'authentification |
| Connexion par e-mail | Aucun parcours indépendant par e-mail (pas de magic link ni mot de passe) dans le périmètre initial |

## Architecture technique cible

### Google OIDC

Le projet utilise Symfony 8.2. La version 8.2 fournit nativement l'authenticator `oidc_login` et le provider OIDC. L'implémentation doit s'appuyer sur ce mécanisme plutôt que sur un bundle OAuth tiers non nécessaire.

Dépendances présentes dans le manifeste Composer de la branche :
- `symfony/security-bundle`, compatible avec Symfony 8.2 ;
- `web-token/jwt-library`, utilisé par l'authenticator OIDC natif.

Le composant `symfony/http-client` est déjà présent dans le manifeste du projet.

Configuration Google attendue :
- issuer : `https://accounts.google.com` ;
- scopes minimaux : `openid`, `email`, `profile` uniquement si le nom d'affichage est nécessaire ;
- redirect URI HTTPS explicite et enregistrée dans Google Cloud ;
- secrets OAuth fournis par variables d'environnement, jamais committés.

La validation cryptographique du jeton, de l'issuer, de l'audience, de l'expiration, de `state`, de `nonce` et du flux PKCE doit rester confiée à l'authenticator Symfony natif. Aucun appel au endpoint `tokeninfo` ne doit remplacer la validation locale de signature.

Le provider applicatif doit :
1. exiger un `sub` non vide ;
2. exiger une adresse e-mail présente et `email_verified = true` ;
3. vérifier l'autorisation initiale par une liste explicite côté serveur ;
4. lier durablement le compte au `sub` Google après le premier provisionnement ;
5. refuser tout changement de `sub` pour un compte existant ;
6. ne jamais déduire un rôle d'un domaine Google, d'un claim de groupe non maîtrisé ou d'une donnée envoyée par le navigateur.

L'e-mail ne constitue pas la clé primaire d'identité. Le `sub` est l'identifiant externe immuable.

### MFA TOTP

La connexion Google ne suffit pas à ouvrir une session d'administration complète.

Après OIDC, le principal reste dans un état pré-MFA. Seules les routes d'enrôlement, de validation TOTP et de récupération sont accessibles tant que le facteur n'a pas été vérifié. Le dashboard, les fragments et toutes les mutations restent refusés.

Le TOTP doit suivre RFC 6238, avec :
- secret aléatoire propre à chaque compte ;
- secret chiffré au repos avec une clé dédiée provisionnée hors dépôt ;
- URI otpauth et QR code d'enrôlement ;
- activation seulement après validation d'un premier code ;
- fenêtre temporelle limitée et comparaison en temps constant ;
- protection anti-rejeu : un pas de temps déjà accepté ne peut pas être accepté une seconde fois ;
- limitation de débit et journalisation des échecs sans journaliser les codes ou secrets.

Si la clé de chiffrement dédiée n'est pas configurée, l'enrôlement et l'authentification MFA doivent échouer de manière fermée. Il ne faut pas utiliser une valeur par défaut ni réutiliser implicitement une clé de démonstration.

### Codes de récupération

Les codes sont générés avec un CSPRNG, affichés une seule fois, stockés sous forme de hash adapté à un secret à forte entropie et consommés atomiquement au premier usage. Leur génération, leur régénération et leur utilisation sont auditées. Une régénération invalide tous les codes précédents.

### SMS : règle de coût stricte

Aucun fournisseur SMS payant ne doit être ajouté. Aucun compte d'essai, crédit temporaire, quota gratuit conditionnel, abonnement, coût de numéro, frais d'envoi ou facturation à l'usage ne doit être présenté comme un service gratuit.

L'architecture peut prévoir une interface d'envoi facultative, mais :
- aucun fournisseur n'est configuré par défaut ;
- l'absence de fournisseur SMS ne modifie pas le parcours TOTP ;
- aucun SMS n'est envoyé sans configuration explicite ;
- un fournisseur n'est admissible qu'après vérification de sa gratuité réelle et durable pour le volume attendu ;
- si cette gratuité ne peut pas être démontrée, la fonctionnalité SMS reste absente.

## Persistance et autorisation

Le projet utilise Doctrine DBAL sans ORM. Le modèle d'administration doit donc être conçu explicitement pour DBAL, sans introduire Doctrine ORM par commodité.

Les données persistées doivent au minimum couvrir :
- compte interne et état actif/suspendu ;
- Google `sub` unique ;
- e-mail vérifié et date de vérification ;
- secret TOTP chiffré, état d'enrôlement et dernier pas TOTP accepté ;
- hashes des codes de récupération ;
- dates de création, dernière authentification et dernière validation MFA.

Les rôles et permissions sont attribués côté serveur. Les routes sont protégées par défaut. Les contrôles d'accès s'appliquent aux contrôleurs **et** aux services applicatifs privilégiés. CSRF reste obligatoire pour les mutations fondées sur une session.

Les secrets, codes, jetons OIDC et cookies ne sont jamais journalisés.

## Séquence d'implémentation initiale

Cette séquence décrit le plan initial. Son état courant est résumé dans la section Statut ; les points non validés restent ouverts dans l'issue #11.

1. Ajouter SecurityBundle et ses dépendances, mettre à jour `composer.lock` avec Composer et vérifier l'installation.
2. Configurer le firewall, les routes OIDC, les sessions et le provider applicatif DBAL.
3. Implémenter le provisionnement fermé des administrateurs et le refus des comptes non autorisés.
4. Implémenter l'état pré-MFA, l'enrôlement TOTP, la vérification, l'anti-rejeu et les limites de débit.
5. Implémenter les codes de récupération et leur consommation atomique.
6. Protéger le dashboard, les fragments, les transitions et les surfaces de démonstration.
7. Ajouter l'audit des opérations privilégiées et le contexte d'initiateur pour Messenger.
8. Ajouter les tests de sécurité et les tests multiplateformes.
9. Actualiser la documentation, l'issue #11 et la PR #10.

## Tests d'acceptation obligatoires

- callback OIDC invalide, état/nonce invalide ou jeton expiré : refus ;
- e-mail absent ou non vérifié : refus ;
- Google `sub` non autorisé : refus sans création de compte ;
- compte suspendu ou `sub` différent : refus ;
- utilisateur OIDC sans MFA : aucune route d'administration accessible ;
- TOTP incorrect, expiré, rejoué ou soumis trop rapidement : refus ;
- code de récupération valide : une seule consommation possible ;
- code de récupération consommé : deuxième usage refusé ;
- absence de clé de chiffrement MFA : échec fermé ;
- utilisateur MFA validé : accès limité aux permissions accordées ;
- anonyme ou utilisateur sans permission : dashboard, fragments et mutations refusés ;
- CSRF invalide : mutation refusée ;
- absence de fournisseur SMS : fonctionnement complet du parcours TOTP.

Aucune validation réelle de Google OIDC ne peut être revendiquée sans identifiants OAuth provisionnés et test de bout en bout sur un endpoint HTTPS contrôlé.

## Interface de connexion multi-méthodes — 26 décembre 2026

La page canonique `/login` présente désormais une sélection visuelle unifiée des méthodes d'authentification. Cette évolution de l'interface ne signifie pas que tous les mécanismes sont implémentés ni activés.

### Méthodes affichées

| Méthode | État dans l'interface | Périmètre / contrat |
|---|---|---|
| Google OIDC | Disponible si les variables OAuth sont configurées | Connexion administrateur, provisionnement fermé, puis MFA TOTP obligatoire |
| Microsoft OIDC | À venir, non cliquable | Fournisseur fédéré prévu par l'Identity Core, issue #13 |
| Apple OIDC | À venir, non cliquable | Fournisseur fédéré prévu par l'Identity Core, issue #13 |
| GitHub OAuth 2.0 | À venir, non cliquable | Adaptateur OAuth 2.0 à réaliser, issue #13 |
| Meta OAuth 2.0 | À venir, non cliquable | Adaptateur OAuth 2.0 à réaliser, issue #13 |
| Adresse e-mail / lien sécurisé | À venir, non cliquable | Authentification native à spécifier et implémenter ; aucun parcours indépendant actif |
| Identifiant et mot de passe | À venir, non cliquable | Authentification native à spécifier et implémenter |
| Passkey / WebAuthn | À venir, non cliquable | Authentification native à spécifier et implémenter |
| Code de récupération | À venir dans la sélection générale | Les codes existants sont un mécanisme de récupération MFA après Google, pas un fournisseur primaire |

### Règles de sécurité

- Seul Google OIDC est actuellement un parcours de connexion administrateur activable par cette page.
- Tous les autres choix sont rendus comme éléments désactivés, sans URL de démarrage ni requête réseau.
- La présence d'un fournisseur dans l'interface ne vaut ni implémentation, ni configuration, ni validation de sécurité.
- Une future activation exige un adaptateur conforme à son protocole réel, des tests positifs et négatifs, un provisionnement explicite et une vérification que l'identité fédérée ne confère jamais à elle seule un rôle administrateur.
- GitHub et Meta relèvent d'OAuth 2.0 dans le contrat Identity Core ; ils ne doivent pas être présentés comme des fournisseurs OIDC.
- L'e-mail, le mot de passe et les passkeys restent hors du périmètre d'authentification administrateur initial tant que leur contrat et leur implémentation ne sont pas validés.
- Quelle que soit la méthode primaire ultérieurement activée pour un administrateur, le parcours doit aboutir à une session pré-MFA puis à une validation MFA avant l'accès aux fonctions administrateur, sauf décision de sécurité formellement révisée.

### Présentation

La page utilise une charte sombre cohérente avec la console, une disposition responsive, des cartes de fournisseur homogènes, des icônes SVG intégrées et des états explicites « Disponible », « Inactif » et « À venir ». Les icônes sont décoratives ; l'état fonctionnel est porté par le libellé et l'élément HTML.

Implémentation de l'interface : commit [5fdffc5](https://github.com/philstephibanez-wq/FrankenPHP-Admin/commit/5fdffc54f4240800d463de86955f74e8fa5fdbf9).

**Validation :** le fichier a été relu sur `main` et la présence des neuf libellés de méthode ainsi que des SVG intégrés a été contrôlée via l'API GitHub. Le rendu navigateur a été observé sur l'environnement de développement le 26 décembre 2026. Les tests automatisés Twig/Symfony et les tests de flux de chaque fournisseur restent à exécuter ; aucun succès CI n'est revendiqué pour cette évolution.
