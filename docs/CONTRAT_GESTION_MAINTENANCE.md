# Contrat — Gestion centralisée de la maintenance des sites

**Statut :** contrat fonctionnel de référence  
**Périmètre :** FrankenPHP Admin  
**Contrat HTTP :** `frankenphp-admin-maintenance-v1`

## 1. Objectif et responsabilité

FrankenPHP Admin est l'autorité qui décide si un site est en maintenance. Il applique cet état au niveau de l'infrastructure d'hébergement, via la configuration Caddy. Tous les sites administrés suivent le même contrat HTTP ; aucun adaptateur applicatif spécifique n'est requis.

Le site hébergé reste responsable du contenu de sa page de maintenance et de son identité visuelle. Il doit respecter le contrat standard. La maintenance n'est donc pas une fonctionnalité facultative du modèle : chaque site doit fournir son endpoint de présentation.

## 2. Unité d'administration

Un **site** est l'unique unité métier administrée par FrankenPHP Admin. Les domaines, virtual hosts et runtime targets sont des paramètres techniques du site. Les applications, modules, back-offices, workflows, utilisateurs et données internes restent hors du périmètre de FrankenPHP Admin.

## 3. Endpoint obligatoire

Chaque virtual host administré doit rendre accessible le chemin suivant sur son propre hostname :

```http
GET /.well-known/frankenphp-admin/maintenance
```

Règles du endpoint :

- réponse HTTP `200 OK` lorsque le endpoint est appelé directement ;
- fichier statique obligatoire : `<virtual-host.document_root>/.well-known/frankenphp-admin/maintenance.html` ; Caddy le sert directement sous le chemin public sans passer par PHP ;
- contenu HTML autonome, propre au site, avec ses ressources intégrées ou accessibles pendant la maintenance ;
- en-tête `Content-Type: text/html; charset=utf-8` ;
- en-tête `Cache-Control: no-store` ;
- aucune authentification visiteur ;
- aucune redirection vers le endpoint lui-même ;
- aucun changement d'état déclenché par cette requête ;
- réponse rapide et indépendante des services applicatifs susceptibles d'être arrêtés.

Le endpoint est une page de présentation, pas une API de commande. Il ne doit pas exposer de secrets ni d'informations internes.

Les virtual hosts d'un même site doivent présenter une page cohérente. Un endpoint absent ou non conforme rend le site non conforme au contrat et doit être signalé dans l'inventaire.

## 4. Activation et traitement des requêtes

FrankenPHP Admin conserve l'état désiré de maintenance et génère la configuration Caddy correspondante. L'application n'active ni ne désactive elle-même le mode.

Quand la maintenance est active :

1. Le chemin standard `/.well-known/frankenphp-admin/maintenance` reste accessible directement et n'est jamais intercepté.
2. Les requêtes de navigation acceptant `text/html` sont redirigées temporairement vers ce chemin avec HTTP `302 Found`.
3. Les autres requêtes reçoivent HTTP `503 Service Unavailable`, sans redirection, avec `Retry-After` lorsque la durée estimée est connue.
4. Les réponses de maintenance ne doivent pas être mises en cache.
5. Les règles de maintenance s'appliquent à tous les chemins du virtual host, sauf les exclusions techniques explicitement définies et documentées (endpoint lui-même et contrôles indispensables).

La redirection est réservée à la présentation HTML. Une API ou une requête non HTML ne doit jamais être convertie en navigation HTML. Les méthodes non sûres (POST, PUT, PATCH, DELETE) ne sont jamais redirigées : elles reçoivent une réponse 503.

La désactivation retire la règle d'interception et rétablit le routage normal du site. Elle ne modifie pas le code ou la configuration interne de l'application.

## 5. Responsabilités

### FrankenPHP Admin

- décide et mémorise l'état désiré de maintenance par site ;
- génère et valide les règles Caddy pour chacun des virtual hosts du site ;
- préserve l'accès direct à l'endpoint standard ;
- applique les réponses 302/503 selon le type de requête ;
- vérifie après application le comportement HTTP observé ;
- distingue état désiré, opération et état observé ;
- journalise les transitions et leurs résultats ;
- empêche qu'une règle soit appliquée à un autre site.

### Site hébergé

- implémente le endpoint standard sur chacun de ses virtual hosts ;
- fournit son propre HTML et ses ressources ;
- garantit que cette page reste disponible lorsque le reste de l'application est indisponible ;
- ne décide pas de l'état global de maintenance ;
- ne redirige pas le endpoint vers lui-même.

Aucun framework, langage, routeur ou template particulier n'est imposé. L'application peut être développée avec la technologie de son choix, à condition de respecter le contrat HTTP.

## 6. Vérification et états

Après activation, FrankenPHP Admin vérifie au minimum :

- que le endpoint standard répond directement en HTTP 200 ;
- que son type de contenu est HTML ;
- qu'une requête HTML ordinaire est redirigée vers le chemin standard ;
- qu'une requête non HTML reçoit HTTP 503 sans redirection ;
- qu'une méthode non sûre n'est pas redirigée ;
- que le chemin standard ne boucle pas.

Après désactivation, une requête de contrôle doit confirmer que le routage normal est rétabli. Un simple succès de commande Caddy ne suffit pas.

États de maintenance : `enabled`, `disabled`, `unknown`, `error`.  
États d'opération : `pending`, `running`, `succeeded`, `failed`.

L'état demandé et l'état observé restent distincts. Toute vérification impossible laisse l'état observé à `unknown` ou `error`, jamais implicitement confirmé.

## 7. Sécurité et fiabilité

- Le processus web ne fonctionne pas avec les privilèges root/administrateur.
- Aucune commande arbitraire ni aucun chemin fourni par une requête HTTP n'est exécuté.
- Les règles Caddy sont générées depuis des déclarations validées.
- Les opérations sont journalisées et protégées contre les doubles exécutions concurrentes.
- Les changements de configuration sont validés avant application.
- Une ressource Caddy partagée fait l'objet d'une analyse d'impact avant toute opération disruptive.
- Une page de maintenance ne doit pas révéler de données sensibles.

## 8. Démonstration et conformité

La démonstration FrankenPHP Admin est un site standard et doit implémenter exactement le même endpoint. Elle est livrée dans chaque distribution publique.

Tout nouveau site doit satisfaire le contrat avant que le contrôle centralisé de maintenance soit activé pour lui. Il n'existe pas de mode `none` ni de mécanisme applicatif de remplacement implicite.

## 9. Critères d'acceptation

- [ ] L'état de maintenance est décidé et piloté par FrankenPHP Admin.
- [ ] Chaque virtual host fournit le endpoint standard.
- [ ] La page reste propre au site et disponible indépendamment du fonctionnement normal de l'application.
- [ ] Les navigations HTML sont redirigées temporairement vers la page.
- [ ] Les API et requêtes non HTML reçoivent HTTP 503 sans redirection.
- [ ] Les méthodes non sûres ne sont jamais redirigées.
- [ ] L'endpoint ne provoque aucune boucle et reste accessible pendant la maintenance.
- [ ] Les états observés sont vérifiés après activation et désactivation.
- [ ] La démonstration respecte le même contrat.
