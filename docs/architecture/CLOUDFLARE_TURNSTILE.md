# Protection anti-robot Cloudflare Turnstile

## Objectif

Turnstile est le mécanisme anti-robot commun prévu pour les formulaires publics de FrankenPHP Admin. Il ne remplace ni l'authentification, ni la vérification d'adresse e-mail, ni la limitation de débit.

## Configuration

Variables d'environnement :

| Variable | Rôle |
|---|---|
| `TURNSTILE_ENABLED` | Active la vérification serveur ; désactivé par défaut |
| `TURNSTILE_SITE_KEY` | Clé publique du widget |
| `TURNSTILE_SECRET_KEY` | Secret privé utilisé uniquement côté serveur |
| `TURNSTILE_HOSTNAME` | Nom d'hôte exact attendu dans la réponse Cloudflare |

Pour le domaine de production, créer le widget dans le tableau de bord Cloudflare Turnstile et autoriser uniquement les noms d'hôte réellement utilisés, par exemple `admin.logandplay.com`. Le hostname attendu doit être celui de l'URL publique du service, pas nécessairement le domaine racine.

Ne jamais placer la clé secrète dans Twig, JavaScript, Git ou un journal. La clé publique peut être rendue dans le widget.

## Contrat de validation

`App\\Security\\TurnstileVerifier` envoie le jeton au endpoint officiel `https://challenges.cloudflare.com/turnstile/v0/siteverify` via Symfony HttpClient.

La validation est refusée par défaut si Turnstile est désactivé, si la configuration manque, si le jeton est invalide, si Cloudflare est indisponible, si le hostname ne correspond pas exactement ou si l'action renvoyée diffère de l'action attendue.

L'adresse IP n'est transmise que si elle est syntaxiquement valide. L'application doit fournir une IP issue de sa configuration de proxy de confiance, jamais un en-tête arbitraire du client.

## Intégration dans les formulaires

`templates/security/_turnstile.html.twig` rend le widget lorsqu'il est activé. Le formulaire doit fournir `turnstile_action` et inclure le fragment. Le contrôleur doit appeler `TurnstileVerifier::verify()` côté serveur avec le jeton POST `cf-turnstile-response`, l'action attendue et l'adresse IP issue du contexte réseau fiable. Une réponse invalide doit interrompre le traitement.

Actions distinctes recommandées : `admin_login`, `registration`, `email_resend`. Une action ne doit jamais être acceptée pour un autre formulaire.

Le dépôt ne comporte pas encore de parcours d'inscription publique ni de contrôleur de renvoi d'e-mail utilisateur. Le service et le fragment sont donc livrés comme infrastructure réutilisable ; ils ne sont pas annoncés comme actifs sur des formulaires qui n'existent pas encore. Le mécanisme ne doit pas être ajouté à la confirmation d'un lien de vérification d'adresse : la possession du lien à usage unique constitue déjà la preuve attendue et un CAPTCHA supplémentaire dégraderait inutilement ce parcours.

## Tests

Le contrat automatisé utilise Symfony MockHttpClient et couvre l'appel POST, le transfert du secret et du jeton, les réponses positives, le jeton vide, le hostname incorrect, l'action incorrecte et l'indisponibilité du fournisseur. Aucun appel réseau réel à Cloudflare n'est effectué par les tests.
