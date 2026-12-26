# Exemple d'exposition de développement via Cloudflare Tunnel (Debian WSL)

> **Cas particulier, non normatif.** Cloudflare est le fournisseur choisi pour cette installation de développement uniquement. FrankenPHP Admin ne dépend pas de Cloudflare et ne l'impose ni pour une installation locale, ni pour une installation publique. Le produit doit pouvoir être hébergé sur toute infrastructure compatible et exposé directement, via un reverse proxy, un CDN ou un tunnel alternatif. Le contrat général est défini dans [Hébergement et modes d'exposition](architecture/HOSTING_AND_EXPOSURE.md).

## Objet et périmètre

Cette procédure décrit l'exposition HTTPS de l'environnement de développement FrankenPHP Admin exécuté dans Debian WSL, au moyen d'un tunnel Cloudflare dédié.

- Hôte public : `admin-dev.logandplay.com`.
- Tunnel Debian : `frankenphp-admin-dev`.
- Identifiant du tunnel : `10b93f18-9a9d-406c-a27c-7c93b896c3dc`.
- Origine : FrankenPHP/Caddy sur `https://127.0.0.1:443`.
- Nom TLS et en-tête Host de l'origine : `frankenphp-admin.local`.
- Service local : `frankenphp`, utilisateur système `frankenphp`.
- Service tunnel : `cloudflared.service`, géré par systemd.

Ce document consigne l'installation observée le 26 décembre 2026. Il ne constitue pas une procédure générique de production ni un installateur reproductible. Les identifiants ci-dessus identifient l'infrastructure de développement ; les fichiers de credentials et certificats privés ne sont jamais versionnés.

## Séparation Windows / Debian

Le tunnel Windows existant est conservé indépendamment :

| Environnement | Tunnel | Usage |
|---|---|---|
| Windows 11 | `logandplay-w11-uwamp` | Sites de l'environnement Windows / UwAmp |
| Debian WSL | `frankenphp-admin-dev` | FrankenPHP Admin de développement |

Le tunnel Windows observé porte l'identifiant `5fb7e235-14b5-41f2-81c0-87a2aa715d6e` et utilise un connecteur `windows_amd64`. La création et l'exploitation du tunnel Debian n'ont pas nécessité de modifier ce tunnel Windows.

Les deux environnements ont leurs propres processus, configurations et credentials. Ne pas partager le fichier JSON de credentials Debian avec Windows.

## Chaîne réseau

```text
Navigateur
  |
  | HTTPS public
  v
Cloudflare DNS / Edge
  |
  | Cloudflare Tunnel : frankenphp-admin-dev
  v
cloudflared.service (Debian WSL)
  |
  | HTTPS vers 127.0.0.1:443
  | SNI = frankenphp-admin.local
  | Host = frankenphp-admin.local
  | CA = Caddy Local Authority
  v
FrankenPHP / Caddy
  |
  v
Application Symfony : /login
```

Le port HTTP local 80 renvoie une redirection permanente (308) vers HTTPS. Le port HTTPS local 443 sert la page `/login` avec le statut 200. L'origine HTTPS est donc utilisée par le tunnel.

## Fichiers et secrets locaux

Les fichiers suivants sont propres à la machine et ne doivent pas être ajoutés à Git :

- `~/.cloudflared/cert.pem` : certificat d'autorisation de la CLI Cloudflare ;
- `~/.cloudflared/10b93f18-9a9d-406c-a27c-7c93b896c3dc.json` : credentials du tunnel ;
- `/etc/cloudflared/10b93f18-9a9d-406c-a27c-7c93b896c3dc.json` : copie root-owned utilisée par le service ;
- `/etc/cloudflared/config.yml` : configuration du connecteur ;
- `/etc/frankenphp/caddy-local-root.crt` : copie publique de l'autorité racine Caddy, en lecture pour le client TLS.

Permissions constatées/configurées : répertoire personnel `~/.cloudflared` en 0700, certificat et credentials personnels en 0600, credentials système en 0600 root:root, certificat racine copié en 0644 root:root. Le certificat racine est un certificat public ; il ne faut jamais copier la clé privée de l'autorité Caddy.

## Configuration du tunnel

La configuration installée dans `/etc/cloudflared/config.yml` est :

```yaml
tunnel: 10b93f18-9a9d-406c-a27c-7c93b896c3dc
credentials-file: /etc/cloudflared/10b93f18-9a9d-406c-a27c-7c93b896c3dc.json

ingress:
  - hostname: admin-dev.logandplay.com
    service: https://127.0.0.1:443
    originRequest:
      originServerName: frankenphp-admin.local
      httpHostHeader: frankenphp-admin.local
      caPool: /etc/frankenphp/caddy-local-root.crt

  - service: http_status:404
```

La validation de la configuration a réussi avec :

```bash
cloudflared tunnel --config /etc/cloudflared/config.yml ingress validate
```

L'option globale `--config` doit être placée avant la sous-commande `ingress validate`.

La route DNS a été créée avec :

```bash
cloudflared tunnel route dns frankenphp-admin-dev admin-dev.logandplay.com
```

Le connecteur est installé et démarré par systemd :

```bash
sudo cloudflared service install
sudo systemctl enable --now cloudflared
```

## Vérifications d'exploitation

Contrôler le service et ses journaux :

```bash
sudo systemctl is-active cloudflared
sudo systemctl --no-pager --full status cloudflared
sudo journalctl -u cloudflared -n 30 --no-pager
```

Valider les règles d'ingress :

```bash
cloudflared tunnel --config /etc/cloudflared/config.yml ingress validate
```

Contrôler le DNS et la réponse HTTPS publique :

```bash
dig +short admin-dev.logandplay.com
curl -sS -o /dev/null -w 'HTTP %{http_code}\\n' \
  --connect-timeout 10 \
  https://admin-dev.logandplay.com/login
```

Contrôler l'origine locale avec le nom d'hôte attendu :

```bash
curl -k -sS -o /dev/null -w 'HTTPS %{http_code}\\n' \
  --resolve frankenphp-admin.local:443:127.0.0.1 \
  https://frankenphp-admin.local/login
```

Le certificat d'origine doit être validé avec la CA Caddy, et non en désactivant la vérification TLS :

```bash
openssl s_client \
  -connect 127.0.0.1:443 \
  -servername frankenphp-admin.local \
  -CAfile /etc/frankenphp/caddy-local-root.crt \
  -verify_hostname frankenphp-admin.local \
  -verify_return_error </dev/null
```

Le code de retour attendu est `Verify return code: 0 (ok)`.

## Résultats constatés le 26 décembre 2026

| Contrôle | Résultat observé |
|---|---|
| Autorisation CLI Cloudflare | Réussie ; `cert.pem` créé dans le home Linux |
| Inventaire initial | Tunnel Windows existant identifié et laissé intact |
| Création du tunnel Debian | Réussie |
| Validation ingress | `OK` |
| Création de la route DNS | CNAME ajouté par Cloudflare |
| Service systemd | `active (running)`, `enabled` |
| Connexions Edge | Trois connexions enregistrées dans le journal au démarrage |
| Validation TLS vers Caddy | `Verify return code: 0 (ok)` |
| DNS public | Résolution confirmée lors du second contrôle |
| Page publique `/login` | HTTP 200 |

Le premier contrôle DNS immédiatement après la création de la route n'a pas résolu le nom. Un contrôle ultérieur a retourné les adresses Cloudflare et la requête HTTPS a répondu HTTP 200. Ce premier échec est donc consigné comme un délai de propagation/résolution observé, pas comme un échec persistant.

Le navigateur Brave a affiché une demande d'accès au réseau local pour le domaine public. L'utilisateur a choisi de bloquer cette autorisation et la page de connexion est restée accessible. La cause exacte de cette demande navigateur n'a pas été identifiée ; aucune permission réseau local n'est requise pour le fonctionnement nominal du tunnel.

## Limites et travaux non validés

L'accès public à la page de connexion est vérifié, mais cela ne valide pas le parcours d'authentification complet.

Restent à vérifier :

- redirection Google OIDC depuis le domaine public ;
- retour réel sur `https://admin-dev.logandplay.com/oidc/callback` ;
- validation du compte administrateur pré-provisionné ;
- transition pré-MFA vers challenge TOTP ;
- validation TOTP et accès administrateur final ;
- comportement du service après arrêt/redémarrage complet de WSL ;
- procédure de renouvellement, rotation et révocation des credentials du tunnel.

Aucun test OAuth Google de bout en bout n'est revendiqué à la date de cette mise à jour. La CI applicative n'a pas été exécutée dans le cadre de cette opération d'infrastructure. Le déploiement est un environnement de développement public, pas une autorisation d'ouvrir le CRUD Site V3 ni de considérer la revue de sécurité comme terminée.

## Dépannage

- **DNS absent juste après la création** : attendre la propagation puis relancer `dig +short`. Vérifier ensuite la route DNS dans Cloudflare.
- **HTTP 502 / erreur d'origine** : contrôler `cloudflared.service`, le port 443 local, le certificat racine Caddy et les journaux du tunnel.
- **Erreur de certificat origine** : vérifier `originServerName`, le SAN `frankenphp-admin.local` et le chemin `caPool`. Ne pas remplacer la validation par `noTLSVerify`.
- **Page locale avec avertissement TLS** : `frankenphp-admin.local` utilise une autorité Caddy locale ; le navigateur public doit utiliser le nom public Cloudflare et son certificat public.
- **WSL arrêté** : le tunnel hébergé dans WSL ne peut pas servir l'application tant que l'environnement WSL et FrankenPHP ne sont pas démarrés.

## Sécurité et exclusions

- Ne jamais committer `cert.pem`, le JSON de credentials, une clé privée Caddy, un fichier `.env.local`, un token de tunnel ou un journal contenant des secrets.
- Ne pas utiliser `noTLSVerify` pour contourner la validation du certificat d'origine.
- Ne pas modifier le tunnel Windows pour dépanner le tunnel Debian.
- Ne pas modifier EZStudio dans le cadre de cette opération.
- Ne pas ouvrir les fonctions CRUD ou les services d'administration au-delà du périmètre déjà protégé.
