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

## Charte graphique de l'interface (v0.1.0.F0a2)

L'interface d'administration adopte une présentation inspirée d'EZScore :
en-tête pleine largeur façon application, panneau de navigation à gauche, contenu à droite.

### Structure

```text
┌──────────────────────────────────────────────────────────────┐
│ app-header : burger · logo + nom + version · recherche ·      │
│              badge env (DEV/PROD) · Session · langue · user     │
├──────────────┬───────────────────────────────────────────────────┤
│ sidebar      │ main (contenu des pages)                        │
│  - logo      │                                                   │
│  - menus     │                                                   │
└──────────────┴───────────────────────────────────────────────────┘
```

La page de connexion (`security/admin_login.html.twig`) masque le header et la sidebar.

### Jetons (CSS custom properties dans `templates/base.html.twig`)

| Jeton | Valeur | Usage |
|---|---|---|
| `--bg` | `#0f1419` | fond de page |
| `--header-bg` | `#710782` | barre d'en-tête (violet profond) |
| `--header-border` | `#4e0559` | liseré du header |
| `--sidebar` | `#0a1017` | panneau gauche |
| `--panel` | `#141e28` | cartes / panneaux |
| `--border` | `#293745` | bordures |
| `--text` | `#eff4fa` | texte principal |
| `--muted` | `#9daab8` | texte secondaire |
| `--green` | `#16a34a` | accent / succès |
| `--blue` | `#5798ef` | accent liens/actions |
| `--badge` | `#17384b` | badges header |

### Règles

- Police : `system-ui` pour le contenu, `Arial / Segoe UI` pour le header (cohérence EZScore).
- La version affichée dans le header provient de la variable d'env `APP_VERSION` (doit suivre le fichier `VERSION`).
- Aucun logo ni couleur ne doit être modifié sans mettre à jour ce document et `CHANGELOG.md`.

## Charte générale (validée le 2026-12-28)

### Identité
- Couple **bleu nuit / violet-magenta** (`#710782`) adapté à FrankenPHP.
- Structure : sidebar organisée (Administration / Compte) + barre supérieure utile (recherche, badge env, langue, contexte).
- Libellés en français, propres et explicites.

### Règles de contraste & état
- Badge de version : **texte blanc sur fond sombre semi-transparent** `rgba(0,0,0,.28)`.
- Navigation : l'entrée active reflète la vue courante (ex. « Se connecter » active sur `/login`) ; ne jamais laisser « Vue d'ensemble » active ailleurs.
- Le **vert vif est réservé aux statuts positifs/serveur** ; le violet `#710782` est la couleur d'action (boutons, liens actifs).

### Mise en page
- Carte centrale du login et zone principale en **pleine largeur, aucune marge** (width: 100%, padding: 0).
- En premier démarrage (aucun admin), les cartes SSO inactives sont **atténuées** (opacité réduite).
- Placeholders lisibles (gris clair), et **indication visuelle de la règle des 10 caractères** sous le champ mot de passe.
- Séparation sidebar/contenu adoucie (bordure discrète, fond sidebar `#0d141c`).
