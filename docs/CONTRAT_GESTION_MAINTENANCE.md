# Contrat — Gestion centralisée de la maintenance des sites

**Statut :** contrat fonctionnel de référence  
**Périmètre :** FrankenPHP Admin  
**Principe directeur :** FrankenPHP Admin pilote les états de maintenance ; chaque site conserve son mécanisme d'application et sa page de maintenance propres.

## 1. Objectif

FrankenPHP Admin doit permettre à un administrateur de consulter, activer et désactiver la maintenance de chaque site depuis une interface centralisée, sans imposer une page de maintenance commune à tous les sites.

La centralisation porte sur le pilotage, l'observation, la journalisation et la vérification des opérations. Elle ne porte pas sur l'identité visuelle ni sur l'implémentation interne de la page de maintenance.

## 2. Modèle des sites

Un **site** est l'unité d'administration, de déploiement, d'exploitation et de maintenance.

Chaque site déclare un mode de composition :
- **MONO** : le site est constitué d'une application principale.
- **MULTI** : le site regroupe plusieurs applications ou composants fonctionnels administrés comme un ensemble cohérent.

MONO et MULTI décrivent la composition fonctionnelle du site. Ils ne déterminent pas à eux seuls le nombre de domaines, de ports, de processus, de serveurs HTTP ou de runtimes.

Un site MONO peut exposer plusieurs domaines. Un site MULTI peut partager un runtime ou utiliser plusieurs runtimes/processus/endpoints. Ces éléments doivent être déclarés selon le déploiement réel ; ils ne sont jamais déduits du seul type MONO/MULTI.

### 2.1 Exemple de référence : EZStudio

EZStudio est **un seul site de type MULTI**, et non trois sites indépendants :
- **EZScore** : application principale destinée aux utilisateurs, avec son back-office utilisateurs ;
- **Orchestrator** : back-office d'administration et d'orchestration ;
- **LAB** : back-office d'administration et laboratoire d'analyse.

La maintenance globale d'EZStudio doit être pilotée au niveau du site et couvrir les composants inclus dans son périmètre déclaré. La composition et les dépendances techniques exactes doivent être vérifiées sur le déploiement réel.

### 2.2 Démonstration FrankenPHP Admin

La démonstration intégrée de FrankenPHP Admin est un site **MONO** indépendant. Elle fait partie intégrante du produit et de chaque livraison publique : application exécutable, ressources, configuration et documentation. Elle ne doit pas être supprimée ou rendue facultative au motif qu'elle est une démonstration.

## 3. Responsabilités

### FrankenPHP Admin

FrankenPHP Admin est responsable de :
- présenter l'état de maintenance de chaque site ;
- demander l'activation ou la désactivation de la maintenance ;
- invoquer le mécanisme déclaré par le site via un adaptateur/contrat explicite ;
- vérifier le résultat effectif de l'opération ;
- journaliser la demande, son exécution, son résultat et les erreurs ;
- distinguer l'état confirmé, l'état désactivé, l'état inconnu et l'état en erreur ;
- empêcher qu'une opération visant un site soit appliquée à un autre site.

### Site administré

Chaque site est responsable de :
- déclarer son mécanisme d'activation et de désactivation ;
- fournir ou désigner sa propre page de maintenance et ses ressources ;
- définir les conditions dans lesquelles la maintenance est considérée effective ;
- préserver son identité visuelle, son contenu et ses règles d'accès ;
- laisser accessibles, lorsque cela est prévu, les points de santé ou d'administration indispensables au contrôle.

FrankenPHP Admin ne doit pas remplacer la page propre au site par une page générique.

## 4. Contrat de maintenance par site

Chaque définition de site doit déclarer une configuration de maintenance explicite. Le contrat logique couvre au minimum :
- **identifiant du mécanisme** : type/adaptateur utilisé ;
- **activation** : opération permettant de demander la maintenance ;
- **désactivation** : opération permettant de demander le retour au fonctionnement normal ;
- **lecture d'état** : moyen de connaître l'état effectif ;
- **vérification** : contrôle indépendant du résultat attendu ;
- **page de maintenance** : référence vers la page ou le mécanisme de rendu propre au site ;
- **périmètre** : site entier ou composants explicitement inclus ;
- **préconditions et erreurs** : conditions d'exécution, délais, erreurs et comportement en cas d'indisponibilité.

Les commandes et paramètres doivent être validés, limités au site ciblé et exécutés avec le moindre privilège. Aucun shell arbitraire ou chemin fourni librement par une requête utilisateur ne doit être exécuté.

Une configuration absente ou invalide ne doit jamais être interprétée comme une autorisation d'utiliser une page générique ou de modifier directement le site.

## 5. Cycle d'une opération

Une demande d'activation ou de désactivation suit le cycle suivant :
1. identifier le site et charger sa configuration déclarée ;
2. vérifier que le mécanisme est configuré et que les préconditions sont satisfaites ;
3. enregistrer l'opération et son état initial connu ;
4. exécuter l'action via l'adaptateur du site ;
5. relire l'état effectif et vérifier le résultat ;
6. enregistrer le résultat, les horodatages et les erreurs ;
7. présenter un état confirmé uniquement si la vérification a réussi.

États d'opération recommandés : **pending**, **running**, **succeeded**, **failed**.

États de maintenance présentés : **enabled**, **disabled**, **unknown**, **error**, avec distinction entre état demandé et état observé lorsque nécessaire.

Une action échouée ou non vérifiable ne doit jamais être présentée comme réussie. Les opérations doivent être idempotentes autant que possible et protégées contre les doubles exécutions concurrentes.

## 6. Maintenance d'un site MULTI

La maintenance d'un site MULTI est pilotée au niveau du site, avec un périmètre explicite.
- Une commande « activer la maintenance du site » vise l'ensemble des applications/composants déclarés dans ce périmètre.
- Les composants peuvent nécessiter des mécanismes techniques distincts.
- FrankenPHP Admin orchestre ces mécanismes sans supposer qu'un composant correspond à un site, un port ou un runtime distinct.
- L'état global est calculé à partir des états observés des composants.
- Si les composants ne sont pas tous dans l'état attendu, l'état global est partiel ou en erreur ; il ne doit pas être affiché comme confirmé.
- L'ordre d'exécution, les dépendances, les contrôles de santé et les éventuelles compensations doivent être définis par la configuration et l'adaptateur du site.

L'interface peut également exposer le détail par composant, sans transformer ces composants en sites indépendants.

## 7. Page de maintenance propre à chaque site

La page de maintenance est une propriété du site administré.
- EZStudio utilise sa page de maintenance native.
- La démonstration FrankenPHP Admin utilise sa propre page.
- Tout autre site utilise sa propre page ou son propre mécanisme déclaré.
- Aucun habillage, logo, texte ou template commun ne doit être imposé.
- FrankenPHP Admin peut afficher un lien ou une indication vers la page déclarée, mais ne doit pas en réécrire le contenu.

Le rendu de la page et l'état de maintenance sont deux responsabilités liées mais distinctes : déclarer une page ne prouve pas que la maintenance est activée, et activer la maintenance ne prouve pas que la page est correctement servie. Les deux doivent être vérifiés selon les capacités du site.

## 8. Sécurité, traçabilité et fiabilité

- Le processus web ne fonctionne pas avec les privilèges root/administrateur.
- Les actions privilégiées passent par des adaptateurs et commandes dédiés, à périmètre restreint.
- Les entrées sont validées et les chemins/références sont confinés au site déclaré.
- Les secrets ne sont jamais stockés dans le dépôt ni exposés dans l'interface ou les journaux.
- Toute transition est journalisée avec site, action, initiateur, dates, résultat et diagnostic expurgé des secrets.
- Les opérations concurrentes sur un même site sont contrôlées.
- Une panne de FrankenPHP Admin ne doit pas laisser croire que l'état a changé.
- Les états non vérifiables restent **unknown** ou **error**, jamais implicitement **disabled**.

## 9. Protection de la plateforme EZStudio pendant l'intégration

L'intégration EZStudio doit commencer par une phase d'inspection en lecture seule.

Aucune modification de la plateforme EZStudio (code, configuration, données, permissions, services, processus, ports ou déploiement) ne peut être effectuée sans autorisation explicite préalable de son propriétaire.

Si le fonctionnement standard de FrankenPHP Admin exige une adaptation côté EZStudio :
1. documenter pourquoi elle est indispensable ;
2. identifier précisément les fichiers, paramètres, services et impacts concernés ;
3. proposer les alternatives qui ne modifient pas EZStudio ;
4. attendre un **GO explicite** avant toute modification.

L'autorisation de travailler sur le dépôt FrankenPHP Admin ne vaut pas autorisation de modifier le dépôt ou l'installation EZStudio.

## 10. Critères d'acceptation

- [ ] Un site MONO et un site MULTI peuvent être déclarés sans règle codée en dur pour un nom de site.
- [ ] Chaque site configure son propre adaptateur et sa propre page de maintenance.
- [ ] L'activation et la désactivation sont disponibles depuis l'administration centrale.
- [ ] L'état observé est vérifié après chaque action.
- [ ] Les états inconnu, partiel et erreur sont représentés sans faux succès.
- [ ] La maintenance globale d'un site MULTI couvre son périmètre déclaré.
- [ ] Le détail des composants d'un site MULTI est consultable sans les transformer en sites autonomes.
- [ ] La page propre à chaque site est préservée.
- [ ] Les opérations sont journalisées, sécurisées et protégées contre les conflits.
- [ ] La démonstration intégrée reste un site MONO livré avec le produit.
- [ ] L'intégration EZStudio est réalisée sans modification de la plateforme tant qu'aucun GO explicite n'a été donné.

## 11. Hors périmètre de ce contrat

Ce contrat ne fixe pas à lui seul :
- les ports ou domaines de chaque application ;
- le nombre de runtimes ou de processus ;
- la technologie exacte d'activation de maintenance d'un site ;
- l'ordre technique des opérations propres à un déploiement ;
- la structure physique définitive des entités et tables.

Ces choix doivent être établis après audit du code et du déploiement, puis traduits en contrats techniques testables.
