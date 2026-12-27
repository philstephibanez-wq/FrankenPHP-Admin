# Identité visuelle et ressources de marque

Ce document décrit les ressources graphiques versionnées de FrankenPHP Admin et leur intégration dans l'interface.

## Fichiers

| Ressource | Usage |
|---|---|
| `public/images/frankenphp-admin-logo.png` | Logo affiché dans la navigation principale et sur la page de connexion. |
| `public/images/frankenphp-admin-logo.svg` | Déclinaison vectorielle du logo, conservée comme ressource SVG. |
| `public/favicon.png` | Icône utilisée par les navigateurs. |
| `public/favicon.svg` | Déclinaison vectorielle de l'icône, conservée dans les ressources publiques. |

Les fichiers PNG sont les ressources actuellement référencées par les templates Twig. Les chemins passent par la fonction Symfony `asset()` afin de respecter la gestion des ressources publiques de l'application.

## Intégration dans les templates

- `templates/base.html.twig` référence `public/favicon.png` et le logo PNG de la navigation.
- `templates/security/admin_login.html.twig` réutilise le même logo PNG sur l'écran de connexion.
- Les dimensions d'affichage sont définies dans les templates ; les fichiers graphiques ne doivent pas être déformés pour les adapter à un emplacement.

Toute évolution de ces ressources doit préserver la lisibilité sur fond sombre, les proportions du visuel et la cohérence entre l'icône et le logo.

## Configuration Symfony générée

Les fichiers `config/reference.php` et `config/schema.json` sont des références de configuration générées pour l'application par l'écosystème Symfony. Ils ne constituent pas une configuration métier spécifique à FrankenPHP Admin. Ils doivent rester cohérents avec les versions de composants installées et ne doivent pas être édités manuellement pour y ajouter des paramètres applicatifs.

## Vérifications

Après modification des ressources ou de leurs références :

1. vérifier que les chemins référencés existent dans `public/` ;
2. vérifier l'affichage du logo dans la navigation et sur la page de connexion ;
3. vérifier le chargement du favicon dans le navigateur ;
4. exécuter les contrôles applicatifs disponibles et vérifier le rendu sur les tailles d'écran prises en charge.
