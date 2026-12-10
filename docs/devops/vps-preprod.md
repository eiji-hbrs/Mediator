# Préproduction sur VPS

> Étape 13 de `PLAN.md`, rédigé par `redacteur-docs` (2026-12-10) à partir de `compose.preprod.yaml`, `.env.preprod.dist`, `docker/Dockerfile.prod`, `docker/nginx/*`, `docker/php/*.prod.*`, `config/packages/framework.yaml`.
> Voir aussi : [github-actions.md](github-actions.md) (images construites par la CI), [docker-setup.md](docker-setup.md) (stack de dev), [overview.md](../architecture/overview.md).

> **Consigne :** le site n'est **jamais** mis en ligne sans la permission explicite de l'utilisateur. Il n'existe **pas encore de VPS** : cette procédure est générique. Le domaine `preprod.exemple.org` est un exemple ; aucune adresse IP ni aucun fournisseur n'est supposé.
>
> **Paiement :** la préproduction garde le paiement factice (`FAKE_PAYMENT_ENABLED=1`, fixé par `compose.preprod.yaml`, décision du 2026-12-10). La production n'utilisera jamais cette valeur : l'image `docker/Dockerfile.prod` force `FAKE_PAYMENT_ENABLED=0` dans `.env`.

---

## 1. Architecture

```mermaid
flowchart LR
    Client["Navigateur"] -->|"HTTPS 443"| RP["Reverse proxy TLS de l'hôte<br/>(Caddy ou nginx + certbot)<br/>authentification HTTP basique"]
    RP -->|"HTTP vers 127.0.0.1:8080<br/>(HTTP_BIND:HTTP_PORT)"| NG
    subgraph Compose["Réseau mediator-preprod_default · 172.30.0.0/24 · passerelle 172.30.0.1"]
        NG["nginx<br/>image mediator-nginx"] -->|"FastCGI :9000"| PHP["php-fpm<br/>image mediator-php"]
        PHP --> DB[("database<br/>MariaDB 11.4<br/>sans port publié")]
        WK["worker<br/>messenger:consume async"] --> DB
        MIG["migrate<br/>profil deploy, à la demande"] --> DB
        PHP -->|"SMTP"| MP["mailer (Mailpit)<br/>profil mailpit"]
        WK -->|"SMTP"| MP
    end
```

| Service | Rôle | Publication |
| --- | --- | --- |
| `nginx` | Front controller, transfert des `.php` vers `php:9000`, sert les uploads produits et les miniatures en lecture seule | `${HTTP_BIND}:${HTTP_PORT}` → `80` (par défaut `127.0.0.1:8080`) |
| `php` | PHP-FPM 8.5, code copié dans l'image, `APP_ENV=prod` | aucune (port 9000 interne) |
| `worker` | Consommateur Messenger (transport `async` : emails de confirmation de commande et messages du formulaire de contact) | aucune |
| `migrate` | Migrations Doctrine, profil `deploy` : jamais lancé par un `up` | aucune |
| `database` | MariaDB 11.4.14, volume `database_data` | aucune |
| `mailer` | Mailpit, profil `mailpit` uniquement | interface web sur `127.0.0.1:${MAILPIT_UI_PORT:-8025}` |

Construction de l'image : `docker/Dockerfile.prod` télécharge le binaire Tailwind, en vérifie la SHA-256 épinglée, compile le CSS (`tailwind:build --minify`) avant `asset-map:compile`, puis supprime le binaire de l'image. Aucune compilation CSS au démarrage du conteneur.

Volumes persistants : `database_data` (base), `uploads` (images produits, **à sauvegarder avec la base**), `media` (miniatures LiipImagine, régénérables), `mailpit_data`. Le dossier `var/` (cache, sessions) n'est **pas** un volume : il est perdu à chaque recréation du conteneur `php` (voir § 12).

---

## 2. Prérequis sur le VPS

- Docker Engine et le plugin Compose v2 (`docker compose version` doit répondre).
- Un utilisateur non root dans le groupe `docker`, ou accès `sudo`.
- Git, pour récupérer le dépôt à la version voulue.
- Pare-feu : ouvrir **22** (SSH), **80** et **443** (HTTP et HTTPS du reverse proxy). Rien d'autre.
- **Attention :** les ports publiés par Docker contournent `ufw`. Un port publié sur `0.0.0.0` est accessible depuis Internet, même si `ufw` n'autorise que 22, 80 et 443. D'où `HTTP_BIND=127.0.0.1` (valeur par défaut) : seul le reverse proxy de l'hôte atteint nginx.
- Reverse proxy TLS sur l'hôte (Caddy, ou nginx avec certbot). Il n'est pas dans le dépôt : voir § 5.

---

## 3. Fichier de variables : `.env.preprod.local`

Le modèle `.env.preprod.dist` est versionné ; la copie `.env.preprod.local` ne l'est jamais (`.gitignore`, `.dockerignore`).

```bash
cp .env.preprod.dist .env.preprod.local
chmod 600 .env.preprod.local
```

### Obligatoires

Compose refuse de démarrer si l'une de ces variables est absente ou vide (syntaxe `${VAR:?message}`).

| Variable | Rôle |
| --- | --- |
| `APP_SECRET` | secret Symfony (signature, jetons CSRF). Générer : `openssl rand -hex 32`. Le changer invalide les sessions. |
| `DB_PASSWORD` | mot de passe de l'utilisateur applicatif MariaDB (`DB_USER`) |
| `DB_ROOT_PASSWORD` | mot de passe root MariaDB |
| `DEFAULT_URI` | URL publique sans `/` final, ex. `https://preprod.exemple.org` (liens des emails envoyés par le worker) |
| `TRUSTED_HOSTS` | expression régulière des noms d'hôte acceptés, points échappés : `^preprod\.exemple\.org$` |
| `TRUSTED_PROXIES` | adresse du proxy de confiance, voir § 4 : `172.30.0.1` |
| `CONTACT_RECIPIENT` | adresse qui reçoit les messages du formulaire `/contact` (`compose.preprod.yaml` : `${CONTACT_RECIPIENT:?…}`, Compose refuse de démarrer si elle est vide). Aucune valeur par défaut en préproduction ; `.env.preprod.dist` la laisse vide. |
| `MAILER_DSN` | `smtp://mailer:1025` (Mailpit, à utiliser avec le profil `mailpit`) ou un SMTP réel (§ 7) |

Générer les trois secrets (hexadécimal : sans caractère spécial dans l'URL de la base) :

```bash
openssl rand -hex 32   # à répéter pour APP_SECRET, DB_PASSWORD et DB_ROOT_PASSWORD
```

**Piège :** les variables `DB_PASSWORD` et `DB_ROOT_PASSWORD` ne sont lues par MariaDB qu'à la **création** du volume `database_data`. Les modifier ensuite ne change pas le mot de passe en base : il faut alors une commande `ALTER USER` dans la base, puis mettre à jour le fichier.

### Facultatives (valeurs par défaut)

| Variable | Défaut | Rôle |
| --- | --- | --- |
| `DB_NAME` | `app` | base applicative (la base de test n'existe pas en préproduction) |
| `DB_USER` | `app` | utilisateur applicatif MariaDB |
| `HTTP_BIND` | `127.0.0.1` | adresse de publication de nginx. **Ne pas la changer** (§ 2). |
| `HTTP_PORT` | `8080` | port de nginx sur l'hôte |
| `IMAGE_TAG` | `preprod` | étiquette des images construites (voir § 9 pour un tag par commit) |
| `MAILPIT_UI_PORT` | `8025` | interface Mailpit sur la boucle locale de l'hôte |

Fixées par `compose.preprod.yaml`, non modifiables depuis ce fichier : `APP_ENV=prod`, `APP_DEBUG=0`, `FAKE_PAYMENT_ENABLED=1`.

---

## 4. Reverse proxy : `TRUSTED_PROXIES` et `TRUSTED_HOSTS`

### `TRUSTED_PROXIES=172.30.0.1`

Le réseau Compose a le sous-réseau fixe `172.30.0.0/24` et la passerelle `172.30.0.1` (`compose.preprod.yaml`). Le reverse proxy de l'hôte appelle nginx par `127.0.0.1:8080` ; le trafic arrive donc dans le conteneur depuis la passerelle, et nginx transmet cette adresse à PHP comme `REMOTE_ADDR` (`fastcgi_params`). Symfony n'accepte les en-têtes `X-Forwarded-*` que si le pair est dans `TRUSTED_PROXIES` ; c'est ce qui rend le site HTTPS aux yeux de Symfony (redirections, cookies `Secure`).

Vérifier la valeur sur le VPS : le journal d'accès de nginx affiche l'adresse qui l'appelle en premier champ.

```bash
docker compose -f compose.preprod.yaml --env-file .env.preprod.local exec nginx tail -n 1 /var/log/nginx/access.log
```

Le premier champ doit être `172.30.0.1` après une requête venue de l'hôte.

**Règles :**
- Ne **jamais** mettre `REMOTE_ADDR` : Symfony ferait confiance à n'importe quel pair, donc à un client qui forge ses en-têtes.
- Une valeur vide désactiverait la confiance : le site ne reconnaîtrait ni HTTPS ni l'IP réelle du client. Compose refuse de démarrer si la variable est absente **ou vide** (`:?`), donc ce cas est bloqué au lancement.
- Si le sous-réseau entre en conflit avec un réseau existant de l'hôte : changer le `subnet` **et** la `gateway` dans `compose.preprod.yaml`, et `TRUSTED_PROXIES` avec la nouvelle passerelle, dans le même changement.
- **Proxy conteneurisé** (Caddy ou autre en conteneur) : mettre ce proxy sur le réseau `mediator-preprod_default` déclaré `external: true`, lui donner une IP fixe et la mettre dans `TRUSTED_PROXIES`. Le réseau doit alors être créé avant la stack. Cette variante n'est pas la configuration décrite ici.

### `TRUSTED_HOSTS`

Symfony refuse tout `Host` qui ne correspond pas à l'expression. Exemple : `^preprod\.exemple\.org$`. Un accès par l'IP du serveur répond une erreur, c'est voulu.

---

## 5. Protection de la préproduction publique

La préproduction est accessible sur Internet et doit rester privée tant que la sécurité n'est pas auditée.

- **Authentification HTTP basique au reverse proxy** (obligatoire avant toute ouverture). Elle protège l'ensemble du site, y compris `/healthz` et `robots.txt`.
- **Anti-indexation** : déjà en place. `robots.txt` répond `Disallow: /` et chaque réponse nginx envoie `X-Robots-Tag: noindex, nofollow` (`docker/nginx/security-headers.conf`).
- **Emails** : Mailpit par défaut, aucun email ne quitte le serveur (§ 7).

### Caddy

```caddyfile
preprod.exemple.org {
    basic_auth {
        testeur <hash-bcrypt>
    }
    reverse_proxy 127.0.0.1:8080
}
```

Générer le hash avec `caddy hash-password` (saisie du mot de passe demandée). Caddy remplace les en-têtes `X-Forwarded-*` entrants par les siens.

### nginx hôte (certbot)

```nginx
server {
    listen 443 ssl;
    server_name preprod.exemple.org;
    # ssl_certificate / ssl_certificate_key : ajoutés par certbot

    auth_basic "Préproduction";
    auth_basic_user_file /etc/nginx/.htpasswd-preprod;

    location / {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-For $remote_addr;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_set_header X-Forwarded-Host $host;
    }
}

server {
    listen 80;
    server_name preprod.exemple.org;
    return 301 https://$host$request_uri;
}
```

Créer le fichier de mots de passe : `sudo htpasswd -c /etc/nginx/.htpasswd-preprod testeur` (paquet `apache2-utils`).

Avec ces réglages, `proxy_set_header` écrase les `X-Forwarded-*` reçus du client : c'est indispensable, sinon un client pourrait forger son IP.

**`X-Forwarded-Host` est obligatoire**, quel que soit le proxy : Symfony n'accepte pas `X-Forwarded-Port` (choix de l'audit de l'étape 13). Sans `X-Forwarded-Host` (ni `Host` conservé), l'application verrait l'hôte amont `127.0.0.1:8080` : les liens des emails et les redirections pointeraient vers `https://domaine:8080/...`. Caddy l'envoie de lui-même ; avec nginx, garder `proxy_set_header Host $host;` et `proxy_set_header X-Forwarded-Host $host;`.

### Mailpit et tunnel SSH

Mailpit n'est pas publié sur Internet : son interface est liée à `127.0.0.1` de l'hôte. Pour la consulter :

```bash
ssh -L 8025:127.0.0.1:8025 utilisateur@hote
# puis ouvrir http://localhost:8025 sur le poste
```

---

## 6. Déploiement

### Séquence

Depuis la racine du dépôt sur le VPS, après `git pull` :

```bash
git pull
C="docker compose -f compose.preprod.yaml --env-file .env.preprod.local"

$C build
$C up -d database
# Sauvegarde de la base avant toute migration (premier déploiement : rien à sauvegarder)
$C exec -T database sh -c 'exec mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --single-transaction "$MARIADB_DATABASE"' > sauvegarde-$(date +%F_%H%M).sql
# Migrations en attente (lecture seule)
$C run --rm --no-deps migrate php bin/console doctrine:migrations:status
# Application des migrations
$C run --rm migrate
# Démarrage ou redémarrage de la stack
$C up -d          # Mailpit démarre aussi si COMPOSE_PROFILES=mailpit (défaut de .env.preprod.dist)
```

Points à connaître :
- `build` construit les images `mediator-php` et `mediator-nginx` ; `migrate` et `worker` réutilisent l'image `mediator-php`.
- `up -d` recrée les conteneurs dont l'image a changé ; `worker` est recréé et redémarre avec le nouveau code.
- Profil `mailpit` : le service `mailer` n'existe que dans ce profil. `.env.preprod.dist` contient `COMPOSE_PROFILES=mailpit`, qui l'active à chaque commande lancée avec `--env-file .env.preprod.local` (vérifié : `config --services` liste alors `mailer`). Si cette ligne est retirée alors que `MAILER_DSN=smtp://mailer:1025`, les emails ne partent pas (le worker réessaie puis les place dans le transport `failed`).
- Le service `migrate` est dans le profil `deploy` : il ne démarre jamais avec un `up`, seulement par `run`.
- Le premier déploiement n'a pas de sauvegarde à faire, mais la base doit exister : `up -d database` la crée.

### Redéploiement

Même séquence. La sauvegarde reste obligatoire dès qu'une migration est en attente (`migrations:status` le montre). Si `migrations:status` ne liste aucune migration à appliquer, la sauvegarde reste recommandée mais la migration est sans effet.

### Vérification après déploiement

```bash
$C ps                                         # tous les services « running », php et database « healthy »
$C exec php php bin/console doctrine:migrations:status   # plus de migration en attente
curl -sI https://preprod.exemple.org/healthz   # ou la vérification équivalente, avec le mot de passe de l'auth basique
```

---

## 7. Emails

| Option | `MAILER_DSN` | Effet |
| --- | --- | --- |
| Mailpit (défaut) | `smtp://mailer:1025` + `COMPOSE_PROFILES=mailpit` | rien ne quitte le serveur ; consultation par tunnel SSH (§ 5) |
| SMTP réel | `smtp://utilisateur:motdepasse@serveur-smtp:587` | de vrais destinataires peuvent recevoir des emails de test : à faire en connaissance de cause |

Le worker envoie les emails de confirmation de commande et les messages du formulaire de contact (expéditeur `app.mailer_from`, destinataire `CONTACT_RECIPIENT`, adresse du visiteur en `Reply-To`) ; `DEFAULT_URI` fournit les liens. Le formulaire de contact n'envoie aucun accusé au visiteur et n'enregistre rien en base. Les échecs d'envoi sont réessayés trois fois (1 s, 3 s, 9 s) puis placés dans le transport `failed`.

Consulter les échecs :

```bash
$C exec php php bin/console messenger:failed:show
```

---

## 8. Sauvegardes

| Donnée | Volume (projet `mediator-preprod`) | Méthode |
| --- | --- | --- |
| Base | `database_data` | `mariadb-dump` (§ 6), avant chaque migration et régulièrement |
| Images produits | `mediator-preprod_uploads` | archive du volume |
| Miniatures | `mediator-preprod_media` | aucune : régénérées à la demande |

Sauvegarde du volume des images :

```bash
docker run --rm -v mediator-preprod_uploads:/src:ro -v "$PWD":/dst alpine \
    tar czf /dst/uploads-$(date +%F_%H%M).tgz -C /src .
```

Restauration de la base (à faire hors trafic, après arrêt de `php` et `worker`) :

```bash
$C stop php worker nginx
$C exec -T database sh -c 'exec mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE"' < sauvegarde-AAAA-MM-JJ_HHMM.sql
$C up -d
```

Les sauvegardes sont sur le VPS : les copier ailleurs. Un fichier de sauvegarde contient les données des comptes (hachés) et des commandes.

---

## 9. Retour arrière

- **Code** : revenir au commit précédent et reconstruire avec un tag par commit, pour garder l'image précédente disponible. Avec le tag par défaut `preprod`, l'image précédente est écrasée.

  ```bash
  git checkout <sha-précédent>
  IMAGE_TAG=<sha-précédent> $C build
  IMAGE_TAG=<sha-précédent> $C up -d
  ```

  La variable passée sur la ligne de commande prime sur `.env.preprod.local`.
- **Migrations** : Doctrine ne les annule pas automatiquement. Revenir à un code antérieur à une migration qui a modifié le schéma peut casser l'application. Dans ce cas, restaurer la sauvegarde prise avant la migration (§ 8), puis redéployer le code correspondant.
- Migrations du dépôt (`migrations/`) : schéma initial ; marque et sous-type ; frais de livraison et marque du snapshot ; table `messenger_messages`. Ne pas exécuter de `migrate:down` en préproduction sans sauvegarde préalable.

---

## 10. Journaux et console

```bash
$C logs -f nginx php worker          # journaux des trois services
$C logs --tail 100 database
$C exec php php bin/console about    # environnement, version de Symfony
$C exec php php bin/console debug:config framework trusted_proxies   # valeur configurée (variable d'environnement lue)
```

nginx journalise dans `/var/log/nginx/` à l'intérieur du conteneur. Les journaux Docker sont limités à 10 Mo × 3 fichiers par service (`x-logging`).

Commande de console qui modifie les données (par exemple une création d'utilisateur) : toujours passer par `$C exec php ...` ou `$C run --rm --no-deps php ...` ; jamais par la base directement sans sauvegarde.

---

## 11. Création du premier administrateur

Le back-office `/admin` est réservé à `ROLE_ADMIN`. La préproduction n'a pas de données de démo (pas de fixtures) : le premier administrateur se crée à la main.

1. Générer le hash du mot de passe (la commande demande le mot de passe) :

   ```bash
   $C run --rm --no-deps php php bin/console security:hash-password
   ```

   Le hash contient des `$` : le copier entre guillemets simples dans la requête SQL.

2. Insérer l'utilisateur. La table `user` (migration initiale) a les colonnes `id BINARY(16)`, `email VARCHAR(180)` unique, `roles JSON`, `password VARCHAR(255)`, `first_name VARCHAR(100)`, `last_name VARCHAR(100)` et `created_at DATETIME`, toutes obligatoires sans valeur par défaut :

   ```bash
   $C exec -T database sh -c 'exec mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE"' <<'SQL'
   INSERT INTO `user` (id, email, roles, password, first_name, last_name, created_at)
   VALUES (UNHEX(REPLACE(UUID(),'-','')), 'admin@exemple.org', '["ROLE_ADMIN"]', '<hash>', 'Admin', 'Preprod', NOW());
   SQL
   ```

   Remplacer `<hash>` par la sortie de l'étape 1. Le nom de la base est passé explicitement (`"$MARIADB_DATABASE"`) : sans cela, `user` n'est pas qualifié et la requête échoue.

**Remarque :** `UUID()` produit un UUID **version 1** (basé sur le temps), et non un UUIDv7 comme les identifiants générés par l'application. Le stockage en `BINARY(16)` et la lecture par Doctrine acceptent les deux versions : il n'y a aucune conséquence fonctionnelle. Le tri chronologique de l'UUIDv7 ne concerne que ce compte.

---

## 12. Limites connues

- **CSP en mode rapport** : `Content-Security-Policy-Report-Only` seulement. Les violations attendues sont l'`importmap` inline et le module d'entrée inline d'AssetMapper, ainsi que le `confirm()` inline d'EasyAdmin. Basculer en `Content-Security-Policy` une fois ces points réglés (`docker/nginx/security-headers.conf`).
- **Adresses email dans les journaux** : les journaux SMTP et le transport `failed` peuvent contenir des adresses de destinataires.
- **Pas de système de fichiers en lecture seule** : `read_only: true` n'est pas configuré sur les services.
- **Sessions et cache perdus au redéploiement** : `var/` n'est pas un volume. Recréer `php` déconnecte les utilisateurs et vide le cache (qui se reconstruit).
- **Pas de limiteur sur le checkout** : c'est la raison de l'authentification HTTP basique (§ 5). La connexion et l'inscription ont leur propre limiteur.
- **Paiement factice actif** : `FAKE_PAYMENT_ENABLED=1` en préproduction. Quiconque franchit l'authentification basique peut « payer » sans rien débiter. Ne jamais reprendre cette valeur en production.
- **En-têtes nginx dans les locations** : une location qui déclare son propre `add_header` perd ceux du niveau supérieur ; `/uploads/products/`, `/assets/`, `/media/cache/` et `/robots.txt` répètent donc `security-headers.conf`. Toute nouvelle location doit faire de même.
- **Limites de taille** : nginx accepte 1 Mo sur toutes les locations, sauf `/admin` (16 Mo, uploads d'images produit et galerie) ; PHP : `post_max_size` 16M, `upload_max_filesize` 3M (`docker/php/php.prod.ini`). Une fiche peut recevoir jusqu'à 6 images de 2 Mo dans une soumission.
- **Reconstruction après édition de nginx** : `docker/nginx/*.conf` est copié dans l'image, donc un changement impose `build` puis `up -d`, sans bind mount.

---

## 13. Checklist avant ouverture

À faire, dans l'ordre. Aucune ouverture sans la permission explicite de l'utilisateur.

- [ ] **Audit `auditeur-securite`** de la stack de préproduction (images, en-têtes, cookies, limiteurs, secrets) et corrections éventuelles.
- [ ] **Test du checkout en HTTPS** à travers le vrai reverse proxy (pas en HTTP direct) :
  - le cookie de session porte l'attribut `Secure` ;
  - les redirections de Symfony pointent vers `https://` ;
  - les formulaires (inscription, connexion, checkout) passent leur contrôle CSRF ;
  - le paiement factice aboutit (succès, refus, abandon) et l'email de confirmation arrive dans Mailpit.
- [ ] **Limiteurs avec deux IP** : depuis deux connexions d'adresses différentes, vérifier que les limites de connexion et d'inscription s'appliquent par IP et non globalement.
- [ ] **En-têtes** : `curl -sI https://preprod.exemple.org/` montre `Strict-Transport-Security`, `X-Robots-Tag`, `X-Content-Type-Options`, `Content-Security-Policy-Report-Only`. `/uploads/products/` les répète.
- [ ] **Adresse réelle du client** : le journal Symfony ou la requête de test voient l'IP du navigateur, pas `172.30.0.1` (§ 4).
- [ ] **Mots de passe de démo absents** : aucun compte `@example.test` n'existe en préproduction.
- [ ] **Sauvegarde de la base et des images** réalisée et restaurée une fois pour vérifier.
- [ ] **Premier administrateur créé** (§ 11) et connexion au back-office vérifiée.
- [ ] **Formulaire de contact** : `CONTACT_RECIPIENT` renseigné ; un message envoyé depuis `/contact` arrive dans Mailpit (ou dans la boîte de test). Rappel : `MAILER_DSN` vers un SMTP réel fait partir les messages vers de vraies adresses.

**À vérifier au premier démarrage** (non testé à ce jour) : la commande `$C run --rm migrate` avec le profil `deploy` (la sélection explicite du service par `run` doit le démarrer sans `--profile`) ; l'avertissement éventuel de PHP-FPM, qui ignore la directive `user` quand le processus n'est pas root (sans conséquence, les processus tournent déjà en `www-data`).
