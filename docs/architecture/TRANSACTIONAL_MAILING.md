# Messagerie transactionnelle

## Statut et périmètre

Le module fournit un transport de courriels transactionnels pour FrankenPHP Admin. Il ne constitue pas un service de boîte de réception, un serveur SMTP entrant ou une plateforme de campagnes marketing.

Le module s'appuie sur Symfony Mailer pour le transport, Symfony Messenger pour l'envoi asynchrone, Twig pour les versions HTML et texte, et Doctrine DBAL pour le suivi des livraisons et les jetons de vérification.

Aucun fournisseur SMTP n'est imposé. Aucun secret de transport ne doit être committé.

## Configuration

Variables d'environnement requises :

| Variable | Rôle |
|---|---|
| `MAILER_DSN` | DSN du transport Symfony Mailer |
| `MAILER_FROM_ADDRESS` | Adresse expéditeur |
| `MAILER_FROM_NAME` | Nom expéditeur |

En développement, utiliser le transport nul pour tester les parcours sans envoi réseau :

```dotenv
MAILER_DSN=null://null
MAILER_FROM_ADDRESS=no-reply@example.test
MAILER_FROM_NAME="FrankenPHP Admin"
```

En production, configurer un serveur SMTP sous contrôle de l'exploitant ou un prestataire choisi explicitement. Exemple de forme de DSN SMTP avec TLS obligatoire :

```dotenv
MAILER_DSN=smtp://USERNAME:PERCENT_ENCODED_PASSWORD@smtp.example.net:587?require_tls=true
MAILER_FROM_ADDRESS=no-reply@example.net
MAILER_FROM_NAME="FrankenPHP Admin"
```

Encoder les caractères réservés des identifiants dans le DSN. Utiliser un gestionnaire de secrets ou des variables d'environnement injectées par le service. Ne jamais placer le vrai DSN dans Git, les journaux ou les tickets.

## Initialisation et exécution

Après configuration de la connexion DBAL et du transport Messenger :

```bash
php bin/console app:mailing:setup
php bin/console messenger:consume async -vv
```

Le worker doit être supervisé par le gestionnaire de processus de la plateforme. L'application web ne doit pas tenter d'envoyer directement les courriels pendant une requête HTTP.

Le transport `async` reçoit les messages d'envoi. Le transport `failed` conserve les messages en échec. Les commandes Symfony Messenger permettent de consulter, rejouer ou supprimer les messages en échec. Le nombre de tentatives automatiques est fixé à zéro dans le transport async actuel : les reprises sont une action d'exploitation explicite.

## Modèles autorisés

Le catalogue refuse les chemins de templates fournis librement. Les identifiants autorisés sont :

- `email_verification` ;
- `security_notification` ;
- `operation_failed`.

Chaque modèle dispose d'une version HTML et d'une version texte. Le contenu métier transmis à Twig doit être constitué de valeurs scalaires contrôlées. Les erreurs techniques brutes, secrets, jetons et données d'identification ne doivent jamais être injectés dans les notifications.

## Suivi des livraisons

La table `admin_mail_deliveries` conserve uniquement les métadonnées utiles : destinataire, objet, modèle, finalité, état, compteur de tentatives, dates et classe d'erreur. Le corps du message et le contexte Twig ne sont pas copiés dans cette table.

États possibles :

- `PENDING` : livraison enregistrée et mise en file ;
- `SENDING` : prise en charge par le worker ;
- `SENT` : transport accepté par Symfony Mailer ;
- `FAILED` : échec du dispatch ou du transport.

`SENT` signifie que le transport a accepté le message, pas que le serveur destinataire l'a remis dans la boîte de réception. Le suivi des rebonds et des accusés de remise dépend du fournisseur et n'est pas inclus.

Un arrêt brutal du worker entre l'envoi SMTP et l'enregistrement de l'état final peut laisser une livraison en `SENDING`. SMTP ne fournit pas de garantie générale d'exécution exactement une fois ; ces cas doivent être rapprochés avec le journal du transport avant toute relance, pour éviter les doublons.

## Vérification d'adresse

`EmailVerificationService` expose les opérations suivantes :

- `requestVerification(subjectId, email)` : crée un jeton aléatoire de 256 bits, ne stocke que son SHA-256, invalide les demandes précédentes non vérifiées du même sujet, puis met le courriel en file ;
- `isPending(token)` : vérifie la forme, l'expiration et l'absence de consommation ;
- `verify(token)` : consomme le jeton une seule fois ;
- `isVerified(subjectId, email)` : permet au futur provider d'identité ou dépôt de comptes de contrôler l'adresse.

La durée de validité est de 30 minutes. La consultation du lien en GET n'effectue pas la vérification : l'utilisateur doit confirmer l'action par POST avec un jeton CSRF. Les jetons sont à usage unique.

Le module est volontairement indépendant du modèle de compte, qui n'est pas encore implémenté dans le dépôt. L'appelant doit fournir l'identifiant interne immuable du compte et vérifier `isVerified()` avant de considérer l'adresse comme validée. Ce module ne crée aucun compte, ne donne aucun rôle et n'ouvre aucune session.

Le lien de vérification est placé dans le message Messenger en attente. L'accès à la base de transport, y compris au transport `failed`, doit donc être réservé au processus d'exploitation. Les messages expirés contenant des liens de vérification doivent être supprimés des transports de rétention. Les réponses HTTP du parcours de vérification sont privées, non cacheables et interdisent le référent ; l'exploitant doit également configurer les journaux d'accès du proxy/serveur pour masquer le segment `/email/verify/<token>`.

## Notifications

`AdminNotificationService` expose :

- `notifySecurityEvent()` pour les événements de sécurité ;
- `notifyOperationFailure()` pour les échecs d'opérations.

Ces services sont prêts à être appelés depuis les flux d'authentification et d'exploitation lorsque leurs destinataires seront fournis par le modèle de comptes et de préférences. Ils ne devinent pas de destinataire et ne diffusent aucune donnée sensible par défaut.

## Sécurité et limites

- Utiliser TLS obligatoire en production.
- Restreindre l'accès au DSN, à la base DBAL et aux transports Messenger.
- Ne jamais journaliser le DSN, les mots de passe, les jetons de vérification ou le contexte complet des messages.
- Les notifications sont transactionnelles ; aucune liste marketing ni mécanisme de désabonnement de campagne n'est créé.
- Aucun fournisseur SMS n'est ajouté.
- Aucun test de livraison réelle n'est revendiqué sans un SMTP de test configuré.


## Transport (2026-12-28)
Le mailing transactionnel part en **SMTP direct** (`MAILER_DSN`), jamais via une redirection Cloudflare.
En dev local, utiliser un catcher (Mailpit/MailHog) : `MAILER_DSN="smtp://127.0.0.1:1025"`.
Bouton « Renvoyer l'e-mail de vérification » sur la page MFA : `POST /admin/mfa/resend-email`.
