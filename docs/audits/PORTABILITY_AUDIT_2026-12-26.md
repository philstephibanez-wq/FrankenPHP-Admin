# Audit de portabilité, d'hébergement et d'exposition

**Date :** 26 décembre 2026  
**Référence auditée :** `main` à `a81ba760cdd385bf20462affbb97726df85e971e`  
**Nature :** audit statique du dépôt GitHub ; aucune exécution du code ni validation locale n'est revendiquée.

## 1. Contrat cible

FrankenPHP Admin doit utiliser un cœur applicatif commun et pouvoir être installé/exploité sur Windows et Linux. Chaque installation choisit indépendamment son exposition :

- **Local** : loopback par défaut ; LAN uniquement sur choix explicite. Aucun domaine public, compte fournisseur, DNS tiers, CDN ou tunnel requis.
- **Public** : activation explicite, HTTPS, hôtes et proxies de confiance limités, authentification et autorisations vérifiées.
- **Hébergement neutre** : machine autonome, serveur dédié, VPS, cloud ou hébergeur compatible. Cloudflare est une intégration facultative, jamais une dépendance du cœur.
- **Client web** : navigateur moderne, quel que soit le système du poste client.

La matrice de qualification est Windows/Linux × local/public. Elle représente une cible, pas un état de livraison.

## 2. Éléments déjà présents

### 2.1 Abstraction de plateforme

Le dépôt contient un premier ensemble de composants sous `src/Platform` :

- détection du système et de l'architecture ;
- résolution d'exécutables ;
- exécution de processus via Symfony Process ;
- résolution de chemins applicatifs ;
- inspection des services systemd et Windows SCM ;
- validation de configuration FrankenPHP.

Les adaptateurs de services sont explicitement en lecture seule. Cette séparation est une bonne base, mais elle ne constitue pas encore une couche complète d'exploitation multiplateforme.

### 2.2 Runtime

Le dépôt contient un catalogue/acquisition de distributions, vérification de digest/attestation, inspection et installation dans un registre. Un extracteur Windows dédié est présent. Les tests de contrat de certains composants Windows sont exécutés dans un job CI Windows.

Limites documentées :
- l'extraction et l'installation natives Windows n'ont pas encore été exécutées sur un runner Windows ;
- les workflows d'installation ne sont pas raccordés aux adaptateurs de plateforme ;
- les services système restent en inspection seule ;
- la couverture CI Windows est partielle et ne remplace pas un test de déploiement réel.

### 2.3 Hébergement et exposition

Les documents `HOSTING_AND_EXPOSURE.md`, `PLATFORM_ABSTRACTION.md` et `INSTALLATION_MULTIPLATEFORME.md` décrivent désormais la neutralité d'hébergement et le choix local/public.

La documentation précise que les installateurs et adaptateurs restent partiellement ou non implémentés. L'exemple Cloudflare WSL est séparé du contrat générique.

## 3. Écarts constatés dans le code

### P0 — Déploiement métier encore Linux et démonstration uniquement

`src/Service/SiteDeploymentService.php` :
- limite explicitement le déploiement au site `demo` ;
- exécute en dur `/usr/bin/sudo` ;
- exécute en dur `/usr/local/lib/frankenphp-admin/apply-demo` ;
- couple une transition métier à un mécanisme d'installation Linux.

Ce service empêche de revendiquer un déploiement Windows et un déploiement générique multi-sites. Il faut remplacer ce couplage par un contrat d'opération de déploiement et des adaptateurs dédiés, avec autorisation, journalisation, validation, sauvegarde et retour arrière. Ne pas élargir les opérations privilégiées à un shell arbitraire.

### P0 — Installateurs absents du dépôt

La documentation décrit `bin/install.php`, `install/linux/install.sh` et `install/windows/install.ps1`, mais ces chemins ne figurent pas dans l'arbre Git de la référence auditée. Aucun installateur livrable n'est donc présent à cette référence.

Il faut soit implémenter ces fichiers, soit corriger immédiatement la documentation pour ne pas présenter des chemins futurs comme une architecture déjà matérialisée. La spécification actuelle les identifie comme objectifs non livrés.

### P0 — Cycle de vie des services non implémenté

`ServiceManagerInterface` expose uniquement `inspect()`. Les adaptateurs systemd et Windows SCM sont en lecture seule. Il n'existe pas encore de contrat séparé pour enregistrer, configurer, démarrer, arrêter ou redémarrer les services.

Toute mutation future devra être séparée de l'interface d'inspection, limitée à des opérations déclaratives autorisées, et testée par plateforme.

### P1 — Configuration Caddy et chemins spécifiques

`SiteConfigurationBuilder` génère encore un chemin de ressources de maintenance Linux sous `/usr/local/share/frankenphp-admin/error-pages`. `CaddyConfigurationManager` prépare des fichiers candidats, mais la préparation, validation et application doivent être distinguées et adaptées aux chemins et capacités de chaque plateforme.

Le contrat Site Model V3 doit conserver des chemins absolus natifs explicites ; ne pas convertir arbitrairement les chemins Windows en chemins POSIX.

### P1 — Runtime Windows et Linux à qualifier

Les classes de distribution savent distinguer Windows et Linux, mais la qualification doit prouver sur des runners natifs :
- téléchargement et vérification des artefacts ;
- extraction sécurisée ;
- installation atomique ;
- exécution du binaire installé ;
- inspection PHP/FrankenPHP/extensions ;
- enregistrement et réouverture du registre ;
- coexistence de plusieurs runtimes.

Un test unitaire de l'extracteur ne vaut pas une installation réelle.

### P1 — Exposition réseau non matérialisée comme profil de déploiement

Le contrat décrit local/public, mais le dépôt doit encore matérialiser et valider une configuration explicite d'exposition : adresse de bind, port, URL canonique, trusted hosts, trusted proxies, TLS, reverse proxy et procédure de retour au mode local.

Le mode local doit rester fonctionnel sans fournisseur tiers. Le mode public ne doit pas être activé par défaut.

### P1 — Dépendances facultatives à isoler

Le service Turnstile communique directement avec l'API Cloudflare. La fonctionnalité est documentée comme désactivée par défaut ; elle doit rester un adaptateur anti-robot optionnel, et non une dépendance nécessaire à l'authentification ou au démarrage de l'application.

Le déploiement Cloudflare Tunnel WSL reste une procédure d'environnement, pas une fonction obligatoire du produit.

### P1 — CI incomplète

Le workflow `php-validation.yml` est déclenché manuellement (`workflow_dispatch`). Il comporte des jobs Linux et Windows, mais les validations Windows ne couvrent pas encore l'installation et le déploiement natifs complets. La suite PHPUnit et les tests d'intégration doivent être exécutés sur les plateformes prises en charge, avec dépendances et extensions cohérentes.

## 4. Séquence de réalisation proposée

1. **Stabiliser les contrats** : `DeploymentAdapterInterface`, contrats d'exposition et de service, modèle de capacités détectées ; définir les erreurs et états observés.
2. **Découpler le déploiement** : supprimer la dépendance `demo`/sudo/script Linux du service métier ; préserver la démonstration comme site livré, mais pas comme limite du gestionnaire.
3. **Compléter les adaptateurs OS** : chemins, processus, services et opérations autorisées Windows/Linux ; garder inspection et mutation séparées.
4. **Matérialiser les profils local/public** : configuration locale par défaut, exposition publique opt-in, TLS et proxies explicites, retour arrière.
5. **Livrer les installateurs** : orchestrateur commun, lanceurs natifs, préflight, installation idempotente et non destructive, sauvegarde, journal et désinstallation.
6. **Qualifier les runtimes** : acquisition, extraction, installation et inspection réelles sur Windows et Linux.
7. **Automatiser la CI** : tests communs sur runners natifs, tests d'intégration et smoke tests de démarrage HTTP ; déclenchement sur push et pull request après stabilisation.
8. **Valider les quatre combinaisons** : Windows local/public et Linux local/public, plus accès depuis navigateurs clients indépendants.

## 5. Critères de sortie

- Clone propre installable sur Windows et Linux.
- Mode local opérationnel sans domaine public ni service tiers.
- Mode public opt-in opérationnel sur une infrastructure non liée à Cloudflare.
- Passage local/public réversible sans réinstallation ni migration des données.
- Gestion de services adaptée à l'OS et explicitement autorisée.
- Aucun chemin système propre à un OS dans le cœur métier.
- Démonstration incluse dans chaque distribution.
- Tests natifs Windows/Linux, sécurité HTTP(S), documentation et procédures de restauration validés.

## 6. Limites de cet audit

Cet audit est fondé sur la lecture des fichiers GitHub de la référence indiquée. Il ne valide pas le dépôt de travail local, les modifications locales non publiées, les services réellement installés, les exécutables disponibles, ni le comportement des quatre configurations sur machines natives. Aucun test applicatif n'a été exécuté dans le cadre de cet audit.
