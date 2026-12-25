# Fédération des connexions — fournisseurs externes

## Décision d'architecture

FrankenPHP Admin possède son propre Identity Core et son propre OpenID Provider. Il est l'autorité d'identité canonique pour ses applications clientes.

Les utilisateurs peuvent se connecter à FrankenPHP Admin avec :
1. une méthode native gérée par FrankenPHP Admin ;
2. Google ;
3. GitHub ;
4. Meta/Facebook ;
5. Microsoft, Apple et d'autres fournisseurs ajoutés ultérieurement.

Après authentification, FrankenPHP Admin délivre ses propres sessions et, pour ses applications clientes, ses propres jetons OIDC. Les applications clientes font confiance à l'issuer FrankenPHP Admin, pas aux fournisseurs externes.

## Schéma

```text
Utilisateur
   |---------------- Méthode native FrankenPHP Admin
   |---------------- Google OIDC
   |---------------- Microsoft / Apple OIDC
   |---------------- GitHub OAuth 2.0
   |---------------- Meta OAuth 2.0
                         |
                  Adaptateurs externes
                         |
                   Identity Core
          compte canonique / sessions / MFA
          rôles / consentements / audit / révocation
                         |
               FrankenPHP Admin OpenID Provider
             Discovery / Authorization / Token / JWKS
                         |
                 Applications clientes OIDC
```

## Ne pas confondre les protocoles

| Fournisseur | Protocole d'authentification | Validation de l'identité |
|---|---|---|
| Google | OpenID Connect | ID Token : signature, issuer, audience, expiration, nonce |
| Microsoft | OpenID Connect | ID Token et métadonnées de confiance |
| Apple | OpenID Connect | ID Token et métadonnées de confiance |
| GitHub | OAuth 2.0 | API officielle GitHub, identifiant utilisateur stable |
| Meta/Facebook | OAuth 2.0 | API officielle Meta, identifiant utilisateur stable |
| Autres | OIDC ou OAuth 2.0 | Adaptateur spécifique au protocole |

GitHub et Meta ne doivent pas être présentés comme des fournisseurs OIDC natifs si le parcours utilisé est OAuth 2.0. Dans ce cas, FrankenPHP Admin échange le code côté serveur, récupère l'identité via l'API officielle, valide l'identifiant stable et rattache ce fournisseur au compte canonique. Il ne fabrique pas un ID Token Google/GitHub/Meta.

## Identity Core

- Identifiant interne immuable, indépendant des fournisseurs.
- Liaison externe indexée par fournisseur + identifiant sujet stable ; OIDC utilise issuer + subject.
- E-mail et nom sont des attributs, jamais des clés de fusion automatique.
- L'ajout d'un fournisseur à un compte existant exige une session récente et la preuve de contrôle du nouveau fournisseur.
- La suppression d'un fournisseur exige qu'une autre méthode de connexion viable subsiste, sauf procédure de récupération vérifiée.
- Jetons d'accès externes chiffrés au repos s'ils doivent être conservés ; conservation minimale, révocation et suppression à la déliaison.
- Aucun jeton externe n'est réutilisé comme jeton d'accès aux applications clientes.

## Adaptateur OIDC générique livré

Un premier adaptateur OIDC générique est disponible dans `src/Identity/Provider/OidcProviderAdapter.php`, avec sa configuration immuable `OidcProviderConfiguration`.

Il prend en charge :
- découverte `/.well-known/openid-configuration` avec comparaison stricte de l'issuer ;
- Authorization Code avec PKCE S256 ;
- échange serveur du code d'autorisation ;
- authentification du client au Token Endpoint par `client_secret_basic` ou `client_secret_post` ;
- récupération JWKS et sélection non ambiguë d'une clé RSA de signature ;
- vérification de signature RS256 par OpenSSL ;
- validation de `iss`, `aud`, `azp`, `sub`, `exp`, `iat`, `nbf` et `nonce` ;
- refus des endpoints non HTTPS, des redirections HTTP automatiques et des en-têtes JWT de références de clés distantes.

Les tests PHPUnit couvrent le parcours d'autorisation, la validation d'un ID Token valide et les refus de signature, issuer, audience, nonce, expiration et clé inconnue.

Le cycle de transaction de connexion est isolé dans `OidcLoginTransactionStore` : state, nonce, redirect URI et code verifier sont conservés côté session serveur, jamais dans l'URL de retour ni dans une table de profil. Le state est indexé par son empreinte SHA-256, expire après cinq minutes, est consommé une seule fois et le nombre de tentatives simultanées est plafonné. Le code verifier est généré aléatoirement et son challenge S256 est transmis au fournisseur.

**Limite explicite :** cet adaptateur n'est pas encore enregistré avec des identifiants client, n'est pas raccordé à un contrôleur de callback ou à la gestion des transactions state/nonce côté session. Il ne rend donc pas encore un bouton Google opérationnel. La validation de `state` reste une responsabilité obligatoire du futur orchestrateur de callback avant l'appel à `resolveIdentity()`.

## Sécurité

- Authorization Code Flow lorsque disponible ; validation de state contre login-CSRF.
- Pour OIDC : nonce, signature, issuer, audience, expiration et redirect URI strictement validés.
- Pour OAuth 2.0 : échange du code côté serveur, scopes minimaux, identité vérifiée via API officielle.
- Aucun compte administrateur créé ou élevé automatiquement par une connexion externe.
- Authentification externe et MFA administrateur sont deux contrôles distincts.
- Secrets clients et callbacks séparés par environnement, jamais dans Git.
- Limitation de débit, audit sans jetons ni secrets, révocation des sessions.
- Aucun SMS payant imposé ; la politique MFA est définie dans le contrat de sécurité.

## Fournisseur OIDC propriétaire

Après authentification (native ou fédérée), FrankenPHP Admin peut agir comme OpenID Provider pour ses clients enregistrés :
- Discovery : `/.well-known/openid-configuration`
- Authorization Code + PKCE obligatoire ;
- Token, JWKS, UserInfo et révocation ;
- redirect URI exactes, scopes minimaux et consentement explicite ;
- clés privées hors dépôt, rotation et révocation ;
- identifiants `sub` stables, de préférence pairwise par client ;
- aucun rôle ou privilège interne exposé aux clients.

## Séquence

1. Identity Core et authentification native.
2. Google OIDC comme premier adaptateur fédéré.
3. Adaptateurs GitHub OAuth 2.0 et Meta OAuth 2.0.
4. Microsoft/Apple OIDC et contrat d'extension fournisseur.
5. OpenID Provider propriétaire et registre de clients.
6. Tests de conformité, d'isolation, de révocation et revue de sécurité.

Ce document est un contrat cible. Il ne signifie pas que les parcours ou endpoints sont déjà implémentés. Aucun changement EZStudio n'est autorisé par ce contrat.
