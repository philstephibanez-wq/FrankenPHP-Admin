# Identité personnelle et fournisseur OpenID Connect

## Statut

Contrat d'architecture initial — branche `feat/personal-identity-oidc-contract`.

Ce document distingue explicitement l'identité personnelle, l'identité d'administration de FrankenPHP Admin et les fournisseurs d'identité externes. Il définit une cible ; il ne signifie pas que les parcours ou endpoints OIDC sont déjà implémentés.

## 1. Objectif

FrankenPHP Admin possède son propre système d'identité (Identity Core) et agit comme fournisseur OpenID Connect (OpenID Provider / OP). Les utilisateurs peuvent s'authentifier auprès de FrankenPHP Admin par une méthode native ou par fédération avec des fournisseurs externes tels que Google, GitHub, Meta/Facebook, Microsoft et Apple.

Après authentification, FrankenPHP Admin émet ses propres sessions et jetons OpenID Connect aux applications clientes enregistrées et autorisées. Les applications clientes font confiance à FrankenPHP Admin et à son issuer, pas directement aux fournisseurs externes.

Google, GitHub, Meta et les autres fournisseurs externes sont des méthodes d'authentification amont. Ils ne remplacent pas l'Identity Core propriétaire et ne sont pas l'issuer des applications clientes.

Les protocoles restent distincts : Google, Microsoft et Apple sont intégrés via OIDC ; GitHub et Meta via OAuth 2.0 et leurs API officielles d'identité. Le contrat d'extension est décrit dans [FEDERATED_LOGIN_PROVIDERS.md](FEDERATED_LOGIN_PROVIDERS.md).

## 2. Architecture et responsabilités

| Composant | Responsabilité |
|---|---|
| Méthode native | Authentification gérée par FrankenPHP Admin |
| Adaptateurs fédérés | Google/Microsoft/Apple OIDC ; GitHub/Meta OAuth 2.0 |
| Identity Core | Comptes canoniques, méthodes liées, sessions, MFA, rôles, consentements, audit et révocation |
| OpenID Provider FrankenPHP Admin | Émission des jetons OIDC pour les clients enregistrés |
| Client Registry | Clients, redirect URI, scopes, secrets et consentements |

Une authentification externe ne confère aucun privilège administrateur. Les jetons des fournisseurs externes ne sont jamais réutilisés comme jetons d'accès des applications clientes.

## 3. Identity Core

Le cœur d'identité doit gérer au minimum :

- un identifiant interne immuable pour chaque personne ;
- un état de compte (pending, active, suspended, disabled, deleted selon la politique de conservation) ;
- les méthodes d'authentification associées et leur niveau de vérification ;
- les attributs de profil explicitement fournis ou vérifiés ;
- les consentements accordés, retirés et leur historique ;
- les sessions, révocations et événements de sécurité ;
- les facteurs MFA et les moyens de récupération ;
- les relations éventuelles avec des fournisseurs externes, sans utiliser leur identifiant comme identifiant interne primaire.

Les adresses e-mail et noms affichés sont des attributs modifiables, pas des identifiants immuables. Une adresse e-mail ne doit jamais être considérée comme preuve suffisante pour fusionner deux comptes.

Le stockage métier doit rester fondé sur Doctrine DBAL ; ne pas introduire Doctrine ORM dans ce périmètre.

### 3.1 Premier socle DBAL livré

Le premier incrément de persistance utilise deux tables initialisées par la commande idempotente `app:identity:setup` :

- `fpa_identity_accounts` : identifiant interne aléatoire immuable, type (`PERSONAL` ou `ADMINISTRATOR`), état (`PENDING`, `ACTIVE`, `SUSPENDED`, `DISABLED`, `DELETED`), e-mail facultatif, indicateur de vérification, nom affiché et horodatages.
- `fpa_identity_provider_links` : compte lié, identifiant du fournisseur, sujet externe stable, e-mail externe facultatif, indicateur de vérification et date de liaison. Une contrainte unique porte sur le couple fournisseur + sujet ; une clé étrangère rattache la liaison au compte.

Le service DBAL `IdentityAccountStore` crée explicitement un compte, rattache un sujet externe à un compte déjà provisionné et retrouve un compte par le couple fournisseur + sujet. Il ne crée jamais de compte lors d'une connexion et ne recherche jamais un compte par e-mail. Deux comptes partageant la même adresse restent distincts.

Cette initialisation suit le modèle de commande de préparation DBAL déjà utilisé par la messagerie ; elle n'est pas un système de migrations versionnées et ne modifie pas une table existante. Les évolutions de schéma devront être traitées explicitement.

## 4. Provisionnement et cycle de vie

Le provisionnement des identités personnelles doit être contrôlé. Aucun endpoint d'inscription publique ne doit être activé par défaut.

Le choix entre invitation, création par l'administrateur, auto-inscription contrôlée ou fédération d'identité doit être explicite avant d'ouvrir le service. Les comptes suspendus ou désactivés ne peuvent pas obtenir de nouveaux jetons.

La suppression doit respecter les obligations de conservation et préserver l'intégrité des journaux d'audit. Les identifiants techniques déjà émis ne doivent pas être réattribués.

La liaison ou la séparation d'un fournisseur externe exige une réauthentification et une preuve de contrôle des deux identités. Une correspondance d'adresse e-mail seule ne suffit pas.

## 5. Fournisseur OpenID Connect natif

FrankenPHP Admin agit comme OpenID Provider (OP) pour les clients enregistrés et autorisés.

### Endpoints requis

- Discovery : `/.well-known/openid-configuration`
- Authorization : `/oauth/authorize`
- Token : `/oauth/token`
- JWKS : `/.well-known/jwks.json`
- UserInfo : `/oauth/userinfo`
- Révocation : `/oauth/revoke`, si les types de jetons concernés sont activés
- Révocation/introspection des sessions et jetons côté administration selon les besoins d'exploitation.

Les chemins définitifs peuvent être adaptés à la convention de routage retenue, mais les métadonnées de découverte doivent publier des URL cohérentes et HTTPS en production.

### Flux et validation

- Authorization Code Flow uniquement pour le socle initial.
- PKCE obligatoire, y compris pour les clients confidentiels.
- Validation stricte de `client_id`, `redirect_uri`, `response_type`, `state` et `nonce`.
- Comparaison exacte des redirect URI enregistrées ; aucune wildcard.
- Authentification du client au Token Endpoint selon son type.
- Validation de l'échange de code à usage unique, de son expiration et de son association au client et au redirect URI.
- Scopes minimaux : `openid`, puis `profile` et `email` uniquement après consentement.
- Pas de scopes ou claims privilégiés accordés implicitement.
- Les clients publics utilisent PKCE et ne possèdent aucun secret embarqué.
- Les secrets des clients confidentiels sont stockés sous forme protégée et peuvent être renouvelés/révoqués.

Les flux Implicit et Resource Owner Password Credentials sont exclus.

### Jetons et clés

- ID Tokens signés avec un algorithme asymétrique explicitement autorisé.
- Claims standards validés : `iss`, `sub`, `aud`, `exp`, `iat`, `nonce` selon le flux.
- Durées de vie courtes et configurées.
- Clés privées hors dépôt, permissions minimales et sauvegarde sécurisée.
- Publication JWKS des seules clés publiques actives et nécessaires à la validation.
- Rotation avec période de chevauchement maîtrisée ; `kid` unique et stable par clé.
- Révocation possible des clients, sessions et refresh tokens si ces derniers sont activés.
- Aucun jeton, secret client ou code d'autorisation dans les journaux.

Le choix entre identifiant `sub` pairwise par client et identifiant public sectoriel doit être arrêté avant la mise en production. Le défaut recommandé est un `sub` pairwise, afin de limiter la corrélation des activités d'une personne entre applications clientes.

## 6. Consentement et données personnelles

Le consentement doit être rattaché à un client identifié, à des scopes précis et à une version de politique. Il doit pouvoir être consulté et retiré.

Le profil n'est transmis qu'à la demande du client et dans la limite des scopes autorisés. L'adresse e-mail n'est communiquée qu'avec le scope `email` et un consentement applicable. Le claim `email_verified` ne vaut que si une méthode de vérification fiable a été exécutée.

Aucun client ne reçoit les rôles internes, les permissions d'administration, les secrets, les facteurs MFA ou les données techniques d'exploitation.

Les données de profil, consentements et événements doivent avoir des durées de conservation définies. Les journaux ne doivent pas contenir de données personnelles superflues.

## 7. MFA et séparation des politiques

La politique MFA administrateur est obligatoire et ne peut pas être contournée par le fournisseur OIDC natif.

La politique MFA personnelle est distincte et configurable selon le niveau de risque et les clients autorisés. Elle doit pouvoir être renforcée pour une opération sensible. Une session personnelle ne satisfait jamais, à elle seule, l'exigence MFA d'une session administrateur.

Les facteurs, codes de récupération et événements de validation ne sont jamais partagés entre les deux espaces de sécurité sans décision explicite et preuve de liaison.

Aucun SMS payant n'est requis par le contrat. Les méthodes retenues doivent être documentées avant implémentation.

## 8. Sécurité du client registry

Chaque client OIDC possède au minimum :

- un identifiant unique ;
- un nom et un propriétaire ;
- un type public ou confidentiel ;
- une liste exacte de redirect URI ;
- des scopes autorisés ;
- un état actif/désactivé ;
- une politique de consentement ;
- des dates de création, modification et dernière utilisation ;
- un mécanisme de rotation/révocation des secrets pour les clients confidentiels.

L'enregistrement et la modification d'un client sont des opérations administratives sensibles, journalisées et protégées par une permission dédiée. Aucun client n'est créé automatiquement à partir d'une requête d'autorisation.

## 9. Tests d'acceptation obligatoires

### Protocoles OIDC

- Discovery et JWKS cohérents.
- Parcours Authorization Code + PKCE complet.
- Refus d'un client inconnu ou désactivé.
- Refus d'une redirect URI inconnue, partielle ou ressemblante.
- Refus de PKCE, state ou nonce invalide.
- Refus d'un code expiré, réutilisé ou associé à un autre client.
- Refus d'un scope non autorisé.
- Vérification des claims, de l'audience, de l'émetteur et des dates.
- Vérification de la rotation de clés et du comportement face à un `kid` inconnu.
- Révocation effective des sessions et jetons concernés.

### Isolation des identités

- Un compte personnel ne peut accéder à aucune route d'administration.
- Un client OIDC ne reçoit jamais de rôle administrateur.
- La suspension d'une identité bloque les nouvelles autorisations.
- Une adresse e-mail identique ne fusionne pas automatiquement deux identités.
- La liaison d'un fournisseur externe exige une preuve de contrôle.
- Une session personnelle sans MFA administrateur ne peut pas exécuter d'action d'administration.

### Consentement et confidentialité

- Les claims non consentis ne sont pas transmis.
- Le retrait de consentement est effectif pour les nouvelles autorisations.
- Les secrets, jetons et facteurs MFA sont absents des journaux.
- Les tests vérifient les refus autant que les parcours valides.

## 10. Séquence de réalisation

1. Finaliser le contrat d'authentification administrateur et le modèle de compte.
2. Concevoir le modèle DBAL Identity Core, en séparant identités personnelles et administrateur.
3. Définir les méthodes d'authentification et les politiques MFA des deux espaces.
4. Implémenter les sessions, révocations et événements d'audit.
5. Implémenter le Client Registry et le consentement.
6. Implémenter Discovery, JWKS et Authorization Code + PKCE.
7. Implémenter Token et UserInfo avec les scopes minimaux.
8. Ajouter rotation de clés, révocation et limitation de débit.
9. Exécuter les tests protocolaires, de sécurité et d'isolation.
10. Ouvrir le service uniquement après validation HTTPS et revue de sécurité.

## 11. Limites

Ce contrat ne déclare aucun endpoint OIDC opérationnel. Il n'autorise pas l'exposition publique d'un fournisseur d'identité avant implémentation et validation des critères ci-dessus.

Il ne modifie pas EZStudio. Toute intégration d'EZStudio devra être enregistrée comme client OIDC explicite, avec redirect URI exacte, scopes minimaux et consentement approprié.


## Parcours de connexion personnelle — premier raccordement applicatif

Le premier parcours applicatif fédéré repose sur Google OIDC. Les identifiants sont fournis exclusivement par l'environnement :

- \`GOOGLE_OIDC_CLIENT_ID\`
- \`GOOGLE_OIDC_CLIENT_SECRET\`

Si les deux variables sont absentes, le fournisseur reste désactivé. Si une seule est renseignée, la configuration est considérée comme invalide. Aucun secret n'est stocké dans le dépôt.

Le registre des fournisseurs est extensible et indexé par identifiant stable. Le service \`PersonalOidcLoginService\` orchestre le démarrage et le callback : il consomme la transaction state à usage unique, délègue la validation OIDC/PKCE au fournisseur, puis recherche le compte par le couple fournisseur + sujet.

La connexion personnelle est refusée si le compte n'existe pas, n'est pas de type \`PERSONAL\` ou n'est pas à l'état \`ACTIVE\`. Aucun compte n'est créé, aucune liaison n'est ajoutée et aucune fusion par e-mail n'est réalisée au login.

Le service ne crée pas lui-même de session authentifiée. Le futur contrôleur devra renouveler l'identifiant de session (\`migrate(true)\`) après validation, puis ne stocker que l'identifiant interne du compte et les attributs de session strictement nécessaires. Ce raccordement HTTP reste subordonné à la mise en place de la politique globale d'authentification et d'autorisation de l'administration ; aucun dashboard ni CRUD n'est ouvert par cet incrément.


## Parcours HTTP personnel — Google OIDC

Le premier parcours HTTP personnel Google est isolé des routes d'administration. Le contrôleur est une classe dédiée dont Twig et le gestionnaire CSRF sont injectés explicitement :

- \`GET /identity/personal/google/start\` initialise une transaction serveur et redirige vers Google.
- \`GET /identity/personal/google/callback\` consomme le state, valide l'identité OIDC, renouvelle l'identifiant de session avec destruction de l'ancien identifiant, puis stocke uniquement l'identifiant interne, le fournisseur et l'heure d'authentification dans la session personnelle.
- \`POST /identity/personal/logout\` exige un jeton CSRF, supprime l'identité personnelle de la session et renouvelle l'identifiant de session.

L'origine publique du callback est configurée par \`PERSONAL_OIDC_BASE_URL\`. HTTPS est obligatoire, sauf pour les origines locales \`localhost\`, \`127.0.0.1\` et \`::1\`. Cette origine doit correspondre exactement à l'URI de redirection enregistrée dans la console du fournisseur Google.

Les erreurs du fournisseur consomment également la transaction state lorsqu'elle est présente. Les réponses ne divulguent pas les détails de l'échec et portent des en-têtes anti-cache et anti-référent.

**Limite de sécurité explicite :** ce parcours établit une session personnelle distincte, mais ne configure pas encore le firewall Symfony et ne protège pas le dashboard ni les mutations d'administration. Il ne faut pas utiliser cette session personnelle comme preuve d'authentification administrateur. L'issue #11 reste bloquante avant toute exposition réseau du backoffice.
