# Hébergement et modes d'exposition

## 1. Contrat produit

FrankenPHP Admin est une application serveur multiplateforme destinée à fonctionner sous **Windows et Linux**. Son interface est accessible depuis un navigateur web moderne, indépendamment du système d'exploitation du poste client.

L'hébergement et l'exposition réseau sont indépendants :
- l'utilisateur choisit l'environnement serveur compatible ;
- l'utilisateur choisit si l'application reste locale ou devient accessible publiquement ;
- l'utilisateur choisit son hébergeur et ses fournisseurs réseau ;
- aucune dépendance à Cloudflare ou à un fournisseur unique ne doit être introduite dans le cœur applicatif.

La matrice cible est :

| Système serveur | Mode local | Mode public |
|---|---:|---:|
| Windows | Oui | Oui |
| Linux | Oui | Oui |

Les systèmes clients (Windows, Linux, macOS, mobiles) accèdent à l'interface au moyen d'un navigateur compatible. Les navigateurs ne doivent pas nécessiter de composant propriétaire ou d'installation spécifique.

Ce tableau définit la cible d'architecture ; il ne signifie pas que tous les installateurs et adaptateurs sont déjà livrés ou validés. Consulter l'état d'implémentation dans l'issue [#7](https://github.com/philstephibanez-wq/FrankenPHP-Admin/issues/7).

## 2. Mode local ou public : décision de l'utilisateur

### Mode local

Le mode local est le comportement de déploiement par défaut :
- écoute limitée à l'interface loopback lorsque l'accès depuis d'autres machines n'est pas demandé ;
- aucun domaine public requis ;
- aucun tunnel, CDN ou compte fournisseur requis ;
- accès LAN possible uniquement si l'utilisateur le configure explicitement ;
- aucune exposition Internet implicite.

### Mode public

L'exposition publique est une option explicite :
- nom DNS ou adresse publique selon l'infrastructure ;
- HTTPS avec validation complète du certificat ;
- reverse proxy ou serveur frontal configuré explicitement ;
- proxy headers et hôtes de confiance définis de manière restrictive ;
- authentification, autorisation, MFA et protections réseau validés avant ouverture ;
- procédure de fermeture ou de retour au mode local documentée.

Passer du mode local au mode public, ou inversement, doit relever d'un changement de configuration réversible, sans réinstallation de l'application et sans migration des données métier.

## 3. Neutralité d'hébergement et de fournisseur

FrankenPHP Admin doit pouvoir être installé sur toute infrastructure satisfaisant ses prérequis techniques et ses contraintes d'exploitation : machine personnelle, serveur dédié, VPS, cloud public, infrastructure privée ou hébergement d'entreprise.

Le produit ne doit pas imposer :
- Cloudflare DNS, Cloudflare Tunnel, Cloudflare CDN ou Turnstile ;
- un fournisseur DNS particulier ;
- un fournisseur de certificats particulier ;
- un reverse proxy particulier au seul titre de l'accès à l'interface ;
- un hébergeur ou un fournisseur cloud déterminé.

Les intégrations fournisseurs doivent rester des adaptateurs optionnels, isolés derrière des contrats. Une installation sans intégration fournisseur doit rester fonctionnelle.

L'administration des sites FrankenPHP/Caddy hébergés demeure le domaine métier du produit. Le fournisseur d'hébergement de FrankenPHP Admin lui-même ne doit pas être confondu avec les serveurs/sites que l'application administre.

## 4. Séparation des responsabilités

Le cœur applicatif ne doit pas contenir de logique propre à un fournisseur d'exposition. Les responsabilités sont séparées :

- **Platform adapters** : détection OS, chemins, processus, services et permissions Windows/Linux.
- **Web runtime** : serveur HTTP(S) et exécution Symfony.
- **Exposure adapters** : liaison réseau, reverse proxy, DNS, certificats, tunnel et CDN, selon les intégrations effectivement implémentées.
- **Security boundary** : trusted hosts/proxies, cookies, sessions, CSRF, authentification, autorisation et MFA.
- **Deployment profile** : choix explicite local/public et paramètres propres à l'installation.

Les interfaces doivent éviter les appels directs à des CLI ou API propriétaires depuis les contrôleurs et services métier. Les opérations d'infrastructure sont explicites, autorisées, journalisées et testables. Aucun shell arbitraire ne doit être exposé.

## 5. Contrats réseau et sécurité

- Les adresses d'écoute et ports sont configurables ; aucune adresse publique ne doit être supposée.
- Les hôtes autorisés et proxies de confiance sont configurés explicitement ; pas de confiance globale implicite.
- TLS est validé de bout en bout selon la topologie retenue. La désactivation de la validation de certificat n'est pas une solution de configuration.
- Les cookies de session, attributs Secure, URL canoniques et redirections doivent être cohérents avec le mode et le schéma réellement utilisés.
- Les en-têtes Forwarded / X-Forwarded-* ne sont acceptés que depuis les proxies explicitement approuvés.
- Le mode public ne doit jamais être activé implicitement par l'installateur.
- L'accès local n'autorise pas à supprimer l'authentification ou les contrôles d'accès.
- Les secrets et certificats privés restent hors du dépôt et sont propres à chaque installation.

## 6. Déploiements de référence

Les documents suivants décrivent des configurations concrètes, non des dépendances du produit :
- [Exemple Cloudflare Tunnel pour Debian WSL](../DEPLOIEMENT_CLOUDFLARE_TUNNEL_WSL.md) : installation actuelle de développement.
- Les procédures futures pourront décrire une exposition directe, un reverse proxy standard ou d'autres fournisseurs, sans modifier le contrat du cœur applicatif.

## 7. Critères d'acceptation

- Le même cœur applicatif fonctionne sur les plateformes Windows et Linux prises en charge.
- Une installation neuve peut être configurée en mode local sans domaine public ni service tiers.
- L'exposition publique est opt-in, documentée et réversible.
- Une installation publique fonctionne avec une infrastructure compatible ne dépendant pas de Cloudflare.
- Le navigateur client n'impose aucune dépendance à son propre système d'exploitation.
- Les paramètres de proxy, d'hôte et de TLS sont vérifiés par des tests de configuration et des tests HTTP.
- Les tests couvrent les profils local et public et les plateformes natives Windows/Linux.
- La documentation et les installateurs n'assimilent jamais l'exemple Cloudflare à une exigence générique.
