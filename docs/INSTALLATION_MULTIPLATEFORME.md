# Installation multiplateforme et runtimes FrankenPHP

**Statut :** spécification de travail, implémentation non livrée  
**Issue de suivi :** [#7 Installateurs Linux/Windows et runtimes FrankenPHP](https://github.com/philstephibanez-wq/FrankenPHP-Admin/issues/7)

## Objectif

Fournir une seule base de code exécutable sur Windows et Linux, avec des données et paramètres propres à chaque installation. Les environnements Windows et Linux peuvent coexister sans partager leurs chemins, journaux, registres ou secrets.

Le mode d'exposition est un choix indépendant de la plateforme :
- **Local** : accès limité à la machine (localhost) ou, si l'utilisateur le choisit, au réseau local.
- **Public** : accès distant depuis Internet, activé uniquement sur décision explicite de l'utilisateur.

Une installation locale n'exige ni domaine public, ni compte chez un fournisseur DNS/CDN, ni tunnel. Une installation publique peut utiliser l'infrastructure réseau et l'hébergeur choisis par l'utilisateur. Voir le [contrat Hébergement et modes d'exposition](architecture/HOSTING_AND_EXPOSURE.md).

## Architecture des installateurs

- `bin/install.php` : orchestration et contrôles communs.
- `install/linux/install.sh` : lanceur Debian/WSL.
- `install/windows/install.ps1` : lanceur Windows 11.

Les lanceurs natifs préparent l'environnement puis délèguent les règles communes au socle PHP lorsque l'environnement PHP requis est disponible.

## Chemins demandés

Le parcours demande et valide les chemins de :
- FrankenPHP ;
- FrankenPHP Admin ;
- Composer.

Il propose des valeurs standard adaptées au système détecté. Toutes les valeurs proposées restent modifiables par l'utilisateur.

## Prérequis

L'installateur inventorie les outils, versions et capacités nécessaires avant toute installation. Il distingue les éléments présents, absents, incompatibles et ceux qui nécessitent une action explicite.

Il ne remplace pas silencieusement une installation existante, n'ajoute pas automatiquement de dépôt tiers et conserve un journal du parcours.

## Runtimes PHP

FrankenPHP est l'unique fournisseur des runtimes PHP administrés par FrankenPHP Admin. Les PHP système ne sont pas enregistrés ni gérés comme runtimes métier.

Le premier parcours d'installation demande obligatoirement une ou plusieurs versions PHP. PHP 8.5 reste la sélection proposée par défaut conformément au contrat produit, mais cette sélection ne signifie pas que le binaire natif officiel courant embarque PHP 8.5.

### Sources de distribution

Le catalogue doit distinguer explicitement les modes de fourniture :

- **Binaire FrankenPHP natif** : version PHP réellement embarquée dans l'artefact officiel compatible avec l'OS et l'architecture.
- **Image officielle FrankenPHP** : version PHP fournie par le tag d'image correspondant, sous réserve que le mode conteneur soit pris en charge par l'installation.
- **Compilation FrankenPHP** : construction contrôlée depuis les sources officielles, avec la version PHP, le profil de compilation et les extensions déclarés.

Ces modes ne sont pas interchangeables. Le parcours doit indiquer si une version est disponible directement, disponible via conteneur, ou nécessite une compilation. Il ne doit pas présenter une version comme installable nativement si aucun artefact compatible n'a été identifié.

Les binaires autonomes officiels peuvent embarquer uniquement la version PHP par défaut du build publié. Les images Docker versionnées et les builds personnalisés constituent des voies distinctes pour d'autres versions. Les versions proposées doivent être découvertes dynamiquement à partir des sources officielles et contrôlées par OS, architecture et mode de distribution. Les sources de référence sont la [documentation FrankenPHP](https://frankenphp.dev/docs/), la [documentation de compilation](https://frankenphp.dev/docs/compile/), la [documentation des builds statiques](https://frankenphp.dev/docs/static/) et les [releases officielles](https://github.com/php/frankenphp/releases).

### Vérifications et registre

Pour chaque distribution installée, l'installateur vérifie :
- la version PHP réellement embarquée ;
- l'identité et la version de FrankenPHP ;
- les extensions effectivement disponibles ;
- les chemins et exécutables associés ;
- le mode de distribution et les informations de provenance.

Les runtimes validés sont enregistrés dans un registre local. Un runtime peut être affecté à plusieurs sites. Le modèle distingue le runtime PHP, l'instance FrankenPHP et le site.

Composer reste un outil indépendant. Son exécution doit utiliser un interpréteur compatible avec les exigences du projet et de ses dépendances ; Composer n'est pas lui-même un runtime de site.


FrankenPHP est l'unique fournisseur des runtimes PHP administrés par FrankenPHP Admin. Les PHP système ne sont pas enregistrés ni gérés comme runtimes métier.

Le premier parcours d'installation demande obligatoirement une ou plusieurs versions PHP. PHP 8.5 est la sélection proposée par défaut, sans présumer que cette distribution est disponible sur chaque système.

La liste des versions proposées doit être construite à partir de distributions FrankenPHP réellement disponibles et compatibles avec le système et l'architecture détectés. Une version ne peut être proposée comme installable sans source de distribution vérifiée.

Pour chaque distribution installée, l'installateur vérifie :
- la version PHP réellement embarquée ;
- l'identité et la version de FrankenPHP ;
- les extensions effectivement disponibles ;
- les chemins et exécutables associés.

Les runtimes validés sont enregistrés dans un registre local. Un runtime peut être affecté à plusieurs sites. Le modèle distingue le runtime PHP, l'instance FrankenPHP et le site.

Composer reste un outil indépendant. Son exécution doit utiliser un interpréteur compatible avec les exigences du projet et de ses dépendances ; Composer n'est pas lui-même un runtime de site.

## Sécurité et non-destruction

- Installation idempotente.
- Aucune suppression de données existantes.
- Aucune substitution silencieuse de versions.
- Sauvegarde des fichiers de configuration avant toute modification.
- Journal d'installation et diagnostics explicites.
- Pas de privilèges administrateur/root permanents.
- Pendant cette phase, aucun service système n'est installé, modifié, démarré, arrêté ou reconfiguré.
- La démonstration intégrée reste incluse dans toute distribution du produit.

## Vérification et état de livraison

Les scripts et fonctionnalités décrits ci-dessus sont des objectifs de réalisation, pas une déclaration de disponibilité. L'issue #7 porte les critères d'acceptation et les validations Linux/Windows. Les sections de cette documentation seront mises à jour à mesure que les fonctionnalités seront implémentées et testées.
