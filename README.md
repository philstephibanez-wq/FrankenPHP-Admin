# FrankenPHP Admin

**Interface d'administration multisite pour FrankenPHP et Caddy.**

FrankenPHP Admin a pour objectif de fournir une console web indépendante pour configurer, superviser et exploiter plusieurs sites hébergés par FrankenPHP/Caddy, depuis une interface unique.

Le projet vise deux plateformes en priorité : **Linux et Windows**. Il repose sur un cœur métier commun, des contrats explicites et des adaptateurs système propres à chaque plateforme.

<p align="left">
  <img alt="PHP 8.4+" src="https://img.shields.io/badge/PHP-8.4%2B-777BB4?logo=php&logoColor=white">
  <img alt="Symfony 8.2" src="https://img.shields.io/badge/Symfony-8.2-black?logo=symfony">
  <img alt="Platforms" src="https://img.shields.io/badge/platforms-Linux%20%7C%20Windows-blue">
  <img alt="License MIT" src="https://img.shields.io/badge/license-MIT-green">
  <img alt="Status" src="https://img.shields.io/badge/status-in%20development-orange">
</p>

---

## Objectifs

FrankenPHP Admin doit permettre de gérer le cycle de vie des sites sans imposer à l'administrateur de manipuler directement les fichiers de configuration ou les commandes système.

Les fonctionnalités ciblées sont :

- **Gestion multisite** : créer, consulter, modifier et supprimer les définitions de sites.
- **Disponibilité** : activer ou désactiver un site.
- **Maintenance** : activer ou désactiver indépendamment le mode maintenance d'un site.
- **Configuration** : valider, générer et appliquer les configurations FrankenPHP/Caddy.
- **Supervision** : consulter l'état des services, les opérations et les journaux.
- **Démonstration intégrée** : fournir un site de démonstration autonome pour vérifier le moteur PHP et son environnement.
- **Exploitation** : proposer des procédures d'installation, de mise à jour, de sauvegarde et de désinstallation documentées.

## Une application, plusieurs plateformes

L'architecture recherchée sépare les règles métier des opérations propres au système d'exploitation.

```text
                    FRANKENPHP ADMIN
                           |
              +------------+------------+
              |                         |
         Coeur applicatif          Interface web
              |
       Contrats / interfaces
              |
        +-----+------+
        |            |
   Adaptateur     Adaptateur
     Linux        Windows
        |            |
   systemd/Caddy  Services/Caddy
   Processus      Processus
   Journaux       Journaux
```

Le cœur applicatif, les écrans, les règles de gestion et les contrats doivent rester communs. Les adaptateurs prennent en charge les différences de services, de processus, de chemins, de permissions et de journaux.

Les installations Windows et Linux conservent leurs propres paramètres, registres, secrets et données d'exploitation.

## Démonstration intégrée

La démonstration fait partie intégrante du produit et doit être livrée avec chaque distribution de FrankenPHP Admin.

Elle fournit une page PHP autonome affichant notamment :

- la version de PHP et le SAPI utilisé ;
- l'état ZTS ;
- l'architecture et la famille du système ;
- la disponibilité d'OPcache ;
- la liste des extensions PHP chargées.

Cette page sert à vérifier l'environnement d'exécution FrankenPHP. Elle n'est pas destinée à être exposée publiquement sans restriction : les informations techniques affichées doivent être accessibles uniquement dans un contexte maîtrisé.

## État du projet

Le dépôt démarre à partir d'un prototype Symfony/Linux existant. La publication et la généralisation de ce socle sont en cours.

| Domaine | État |
|---|---|
| Application Symfony et tableau de bord | Prototype existant |
| Registre des sites | Prototype existant |
| États ON/OFF et maintenance | Prototype existant |
| Génération de configuration Caddy | Prototype existant |
| Traitement asynchrone des opérations | Prototype existant |
| Site de démonstration intégré | Existant, à intégrer à la distribution |
| CRUD multisite complet | À finaliser |
| Déploiement Linux générique | À généraliser |
| Adaptateur Windows | À développer |
| Installateurs Windows et Linux | À développer |
| Tests de compatibilité interplateformes | À développer |
| Documentation d'exploitation complète | À développer |

**Important :** le prototype de départ contient encore une partie du déploiement liée à une installation Linux particulière et au site de démonstration. La gestion multisite générique et l'adaptateur Windows ne sont pas annoncés comme disponibles tant qu'ils ne sont pas implémentés et testés.

## Socle technique actuel

Le prototype de référence utilise :

- PHP 8.4 ou supérieur ;
- Symfony 8.2 ;
- Composer 2 ;
- FrankenPHP ;
- Caddy ;
- Symfony Messenger pour le traitement asynchrone.

Les versions exactes des dépendances PHP sont consignées dans `composer.lock`. Les prérequis et versions cibles seront précisés pour chaque plateforme dans la documentation de distribution.

## Installation

Les installateurs multiplateformes sont dans la feuille de route. La procédure ci-dessous décrit uniquement la préparation du code Symfony ; elle ne configure pas encore à elle seule les services système.

```bash
git clone https://github.com/philstephibanez-wq/FrankenPHP-Admin.git
cd FrankenPHP-Admin

composer install
cp .env.example .env.local
```

Configurer ensuite les variables propres à l'installation dans `.env.local`. Ne jamais publier ce fichier ni y placer des secrets dans le dépôt.

Consulter la documentation d'installation avant toute utilisation sur un serveur. Le déploiement système automatisé n'est pas encore généralisé.

## Principes de sécurité

- Le processus web ne doit pas fonctionner avec des privilèges administrateur/root.
- Les opérations privilégiées doivent passer par des commandes dédiées, limitées et validant leurs paramètres.
- Les secrets, certificats privés, registres de production, journaux et bases runtime restent hors du dépôt.
- Une configuration candidate doit être validée avant son application.
- Toute opération de déploiement doit prévoir une sauvegarde et une procédure de retour arrière.
- La démonstration doit être locale ou protégée.

## Contrat de maintenance par site

Le contrat fonctionnel de référence est documenté dans [`docs/CONTRAT_GESTION_MAINTENANCE.md`](docs/CONTRAT_GESTION_MAINTENANCE.md). Le modèle cible est site-centric : chaque Site porte son contrat HTTP et sa page statique de maintenance ; les classifications MONO/MULTI et les sous-applications ne font pas partie du modèle V3.

## Identité visuelle

Les ressources du logo et du favicon, leurs usages dans les templates et les règles de maintenance sont décrits dans [Identité visuelle et ressources de marque](docs/architecture/BRANDING_ASSETS.md).

## Documentation

La documentation sera organisée autour des sujets suivants :

- installation et prérequis par plateforme ;
- architecture et contrats des adaptateurs ;
- configuration des sites ;
- exploitation et supervision ;
- sauvegarde, restauration et mise à jour ;
- sécurité et dépannage.

Les procédures Windows et Linux seront documentées séparément lorsque leurs implémentations seront disponibles.

## Feuille de route

1. Extraire et stabiliser le cœur métier du prototype.
2. Généraliser le registre et les opérations CRUD multisites.
3. Définir les contrats système indépendants de l'OS.
4. Finaliser l'adaptateur Linux.
5. Développer l'adaptateur Windows.
6. Livrer les installateurs et les procédures de mise à jour.
7. Mettre en place les tests unitaires, d'intégration et de compatibilité communs.
8. Finaliser la documentation utilisateur et administrateur en français et en anglais.

## Licence et attribution

FrankenPHP Admin est distribué sous licence **MIT**. Le texte de la licence et l'avis de copyright sont fournis dans le fichier [LICENSE](LICENSE).

Copyright (c) 2026 Steve Ibanez.

La licence MIT autorise l'utilisation, la modification et la redistribution, y compris commerciale, sous réserve de conserver l'avis de copyright et la notice de licence dans les copies ou parties substantielles du logiciel.

---

**Dépôt :** [philstephibanez-wq/FrankenPHP-Admin](https://github.com/philstephibanez-wq/FrankenPHP-Admin)


## Portabilité, hébergement et exposition réseau

Le contrat produit est défini dans [Hébergement et modes d'exposition](docs/architecture/HOSTING_AND_EXPOSURE.md). FrankenPHP Admin doit fonctionner sous Windows et Linux, être administrable depuis un navigateur web moderne et pouvoir être exploité en mode local ou public, au choix de l'utilisateur. Le produit ne dépend d'aucun hébergeur, fournisseur DNS, CDN, reverse proxy ou tunnel particulier.

Cloudflare est utilisé pour l'environnement de développement actuel uniquement. Cette installation constitue un exemple d'intégration facultative ; elle ne définit ni une dépendance du produit ni une architecture obligatoire.

## Installation multiplateforme et mises à jour

Le contrat de travail des installateurs Linux/WSL et Windows, de la sélection des distributions PHP FrankenPHP et du registre local des runtimes est documenté dans [Installation multiplateforme](docs/INSTALLATION_MULTIPLATEFORME.md). Son état d'implémentation et ses critères de validation sont suivis dans [l'issue #7](https://github.com/philstephibanez-wq/FrankenPHP-Admin/issues/7).

La détection des nouvelles versions de FrankenPHP Admin est suivie séparément dans [l'issue #8](https://github.com/philstephibanez-wq/FrankenPHP-Admin/issues/8). La détection et l'installation d'une mise à jour sont deux opérations distinctes ; aucune mise à jour automatique n'est prévue.

Ces fonctions restent en développement tant que les scripts, contrôles et tests Windows/Linux ne sont pas livrés et validés.


## Contrats d'architecture

- [Modèle Site V3 — contrat métier site-centric](docs/architecture/SITE_MODEL_V3.md)\n- [Registre Site Model V3 et génération de candidat](docs/architecture/SITE_MODEL_V3_REGISTRY.md)
- [Schéma JSON Site V3](schemas/site-v3.schema.json)
- [Gestion des runtimes FrankenPHP](docs/architecture/PHP_RUNTIME_MANAGEMENT.md)
- [Découverte des distributions FrankenPHP](docs/architecture/FRANKENPHP_DISTRIBUTION_DISCOVERY.md)
- [Schéma du catalogue de distributions V1](schemas/frankenphp-distribution-catalog-v1.schema.json)
- [Abstraction multiplateforme](docs/architecture/PLATFORM_ABSTRACTION.md)

Le modèle V3 est le contrat cible. Le modèle V2 est conservé uniquement comme format historique pendant la migration.



## Authentification et autorisation administrateur

Les choix validés pour le fournisseur Google OIDC, le provisionnement fermé des administrateurs, le TOTP obligatoire, les codes de récupération et l'absence de SMS payant sont détaillés dans [les décisions d'authentification](docs/architecture/ADMIN_AUTHENTICATION_DECISIONS.md). Ce document décrit le contrat cible ; il ne signifie pas que les mécanismes sont déjà implémentés.


Le constat de sécurité et les prérequis à toute exposition réseau ou ouverture du CRUD Site V3 sont consignés dans le [contrat d'authentification et d'autorisation administrateur](docs/architecture/ADMIN_AUTHORIZATION_CONTRACT.md). À ce stade, le dashboard et les routes de transition ne disposent pas d'une authentification applicative vérifiée ; le jeton CSRF ne remplace pas un contrôle d'identité ou de permissions. Ne pas exposer l'application à un réseau non maîtrisé avant implémentation et validation du contrat.


## Messagerie transactionnelle

FrankenPHP Admin intègre Symfony Mailer, Symfony Messenger et des modèles Twig pour les messages transactionnels. Le contrat, la configuration SMTP, les commandes d'initialisation et les limites opérationnelles sont décrits dans [la documentation de messagerie](docs/architecture/TRANSACTIONAL_MAILING.md).

La messagerie est désactivée tant qu'un transport et une adresse expéditeur valides ne sont pas configurés. En développement, `MAILER_DSN=null://null` permet de tester les parcours sans envoyer de message. En production, utiliser un transport SMTP TLS et protéger les secrets hors du dépôt.

Initialiser les tables de suivi et de vérification avec `php bin/console app:mailing:setup`, puis démarrer un worker avec `php bin/console messenger:consume async`. La vérification d'adresse est fournie comme service réutilisable associé à un identifiant interne stable ; elle ne crée pas à elle seule un compte utilisateur ni une session d'administration.


## Messagerie transactionnelle

FrankenPHP Admin intègre Symfony Mailer, Symfony Messenger et des modèles Twig pour les messages transactionnels. Le contrat, la configuration SMTP, les commandes d'initialisation et les limites opérationnelles sont décrits dans [la documentation de messagerie](docs/architecture/TRANSACTIONAL_MAILING.md).

La messagerie reste sans envoi effectif tant qu'un transport et une adresse expéditeur valides ne sont pas configurés. En développement, `MAILER_DSN=null://null` permet de tester les parcours sans envoyer de message. En production, utiliser un transport SMTP TLS et protéger les secrets hors du dépôt.

Initialiser les tables avec `php bin/console app:mailing:setup`, puis démarrer un worker avec `php bin/console messenger:consume async`. La vérification d'adresse est fournie comme service réutilisable associé à un identifiant interne stable ; elle ne crée pas à elle seule un compte utilisateur ni une session d'administration.


## Protection anti-robot

Le socle Cloudflare Turnstile et son fragment Twig réutilisable sont documentés dans [CLOUDFLARE_TURNSTILE.md](docs/architecture/CLOUDFLARE_TURNSTILE.md). La validation serveur est fail-closed. Le widget n'est activé qu'après configuration des variables `TURNSTILE_*`. Les formulaires publics d'inscription et de renvoi d'e-mail restent à raccorder lorsqu'ils seront implémentés.


## Déploiement de développement via Cloudflare Tunnel

L'environnement FrankenPHP Admin exécuté dans Debian WSL est publié, à titre d'exemple d'exposition publique facultative, sur [admin-dev.logandplay.com](https://admin-dev.logandplay.com/login) au moyen du tunnel Cloudflare dédié `frankenphp-admin-dev`. Le tunnel Windows `logandplay-w11-uwamp` reste indépendant et inchangé. La configuration HTTPS de l'origine Caddy, les fichiers locaux exclus de Git, les commandes de contrôle et les limites de validation sont consignés dans [la procédure Cloudflare Tunnel pour Debian WSL](docs/DEPLOIEMENT_CLOUDFLARE_TUNNEL_WSL.md).

**État au 26 décembre 2026 :** la page publique `/login` répond HTTP 200 et le certificat TLS de l'origine est validé par l'autorité locale Caddy. Le parcours Google OIDC et le challenge MFA n'ont pas encore été testés de bout en bout sur le domaine public. Cette exposition reste un environnement de développement ; elle ne vaut pas validation de sécurité de production ni autorisation d'ouvrir le CRUD Site V3.

L'état détaillé des écarts et la séquence de réalisation sont consignés dans [l'audit de portabilité et d'hébergement](docs/audits/PORTABILITY_AUDIT_2026-12-26.md).
