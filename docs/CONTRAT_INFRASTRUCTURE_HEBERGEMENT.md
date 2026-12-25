# Contrat — Administration de l'infrastructure d'hébergement

**Statut :** contrat fonctionnel de référence  
**Périmètre :** FrankenPHP Admin

## 1. Responsabilité du produit

FrankenPHP Admin administre l'infrastructure qui héberge les sites :

- serveurs et instances FrankenPHP ;
- serveurs et configurations Caddy ;
- sites hébergés et leur cycle de vie ;
- domaines, virtual hosts, listeners, ports et TLS ;
- runtimes PHP, profils de build et extensions observées ;
- disponibilité technique, supervision et journaux d'exploitation ;
- opérations d'infrastructure autorisées, vérifiées et auditables.

Un site est l'unité métier administrée. Ses domaines, virtual hosts et runtime targets sont des paramètres techniques explicites, pas des applications métier supplémentaires.

## 2. Autonomie des applications

Les applications hébergées conservent leur autonomie. FrankenPHP Admin ne prend pas en charge leur fonctionnement interne.

Sont hors du périmètre métier de FrankenPHP Admin : modules, fonctionnalités, workflows, utilisateurs, droits internes, back-offices, traitements, files de travail, tâches métier, bases de données applicatives, contenus et décisions fonctionnelles.

## 3. Frontière entre hébergement et application

| Sujet | Responsable |
|---|---|
| Démarrer/arrêter un service FrankenPHP ou Caddy | FrankenPHP Admin, selon les permissions et dépendances déclarées |
| Déclarer un site, ses domaines et ses virtual hosts | FrankenPHP Admin |
| Générer et valider la configuration d'hébergement | FrankenPHP Admin |
| Version PHP, build profile, extensions et runtime observé | FrankenPHP Admin |
| Code, routes et logique métier | Application |
| Authentification et autorisations métier | Application |
| Données et migrations applicatives | Application |
| Présentation et contenu des pages applicatives | Application |
| État global de maintenance du site | FrankenPHP Admin |
| Contenu de la page de maintenance | Application, selon le contrat HTTP commun |

## 4. Contrat de maintenance commun

La maintenance est pilotée par FrankenPHP Admin au niveau de Caddy. Tous les sites doivent implémenter le contrat HTTP `frankenphp-admin-maintenance-v1` :

```http
GET /.well-known/frankenphp-admin/maintenance
```

Le endpoint public `/.well-known/frankenphp-admin/maintenance` est réécrit par Caddy vers le fichier statique `<site-root>/.well-known/frankenphp-admin/maintenance.html`, sans passer par PHP. Il retourne une page HTML propre au site, en HTTP 200, avec `Content-Type: text/html; charset=utf-8` et `Cache-Control: no-store`. Il ne nécessite aucune authentification visiteur, ne déclenche aucun changement d'état et doit rester disponible indépendamment des fonctions applicatives normales.

Lorsque la maintenance est active, Caddy redirige temporairement les navigations HTML vers ce endpoint (HTTP 302). Les requêtes non HTML et les méthodes non sûres reçoivent HTTP 503 sans redirection, avec `Retry-After` lorsque la durée estimée est connue. Le endpoint lui-même reste exclu de l'interception.

Le contenu et l'identité visuelle de la page restent sous la responsabilité du site. Aucun framework, langage ou template n'est imposé. En revanche, le respect du contrat HTTP est obligatoire pour tous les sites administrés.

Les états désiré, opérationnel et observé sont distincts. La réussite d'une commande ne prouve pas que le comportement HTTP attendu est effectif.

## 5. Modèle de configuration

Chaque site déclare explicitement son identité, son niveau de protection, ses virtual hosts, leurs hostnames/listeners/ports/TLS, leurs document roots natifs absolus et ses runtime targets. Chaque document root désigne la racine des fichiers statiques propres au VirtualHost ; le chemin de maintenance est résolu sous `.well-known/frankenphp-admin/maintenance.html`. Il n'est jamais déduit d'un identifiant ou d'un chemin de runtime.

La configuration de maintenance référence le contrat commun et son endpoint fixe ; elle ne permet pas de choisir librement une route, un adaptateur ou une URL de page. Les paramètres d'infrastructure partagés (serveur, service, runtime) doivent être identifiés explicitement. Le produit ne doit pas déduire qu'un service appartient exclusivement à un site.

Toute opération disruptive sur une ressource partagée exige une analyse des dépendances et des impacts.

## 6. Sécurité et exécution

- Pas de shell arbitraire depuis l'interface.
- Pas de commande ou chemin fourni librement par une requête HTTP.
- Configuration Caddy générée depuis des déclarations validées et contrôlée avant application.
- Secrets hors du dépôt, des déclarations et des journaux.
- Inventaire des sites dépendants avant arrêt ou redémarrage d'une ressource partagée.
- Confirmation explicite pour les opérations disruptives.
- Vérification indépendante après opération ; les états non vérifiés restent `unknown` ou `error`.
- Journalisation du site, de la ressource, de l'action, de l'initiateur, des dates et du résultat.

## 7. Démonstration

La démonstration est un site hébergé standard administré par le même modèle que les autres sites. Elle reste incluse dans chaque livraison publique et implémente le contrat HTTP commun de maintenance.

## 8. Critères d'acceptation

- [ ] FrankenPHP Admin administre les serveurs et l'infrastructure d'hébergement.
- [ ] Un site est l'unité métier unique.
- [ ] Les applications hébergées restent autonomes.
- [ ] Aucune connaissance métier d'une application cliente n'est requise.
- [ ] Tous les sites respectent le même endpoint HTTP de maintenance.
- [ ] Caddy applique la maintenance sans API applicative d'activation/désactivation.
- [ ] Les ressources partagées ont un inventaire de dépendances avant toute opération disruptive.
- [ ] Les états demandés et observés sont distincts.
- [ ] La démonstration est livrée et administrée comme un site standard.
