# Chat

A self-hosted, browser-only text chat for one community: Channels, Direct Conversations, Replies, Mentions, Reactions and Attachments, delivered live. You run it with Docker Compose and configure it afterwards in the Admin Panel. Apart from a few start-up values, there are no configuration files to edit.

## Requirements

- A Linux server with Docker Engine and the Compose plugin (`docker compose version` should print v2 or later).
- About 1 GB of RAM for a small community.
- For HTTPS: a domain name whose DNS points at the server, with ports 80 and 443 reachable from the internet.

## Install

1. Create a directory and download `docker-compose.yml` from the [latest release](../../releases/latest):

    ```sh
    mkdir chat && cd chat
    # Save docker-compose.yml from the release page into this directory.
    ```

2. Optional: create a `.env` file in the same directory to change the defaults. Compose reads it automatically.

    | Variable                               | Default                       | Meaning                                                                                      |
    | -------------------------------------- | ----------------------------- | -------------------------------------------------------------------------------------------- |
    | `APP_URL`                              | `http://localhost:8080`       | The address people use to open Chat. Read **once**, on the first start.                      |
    | `HTTP_PORT`                            | `8080`                        | Host port for plain HTTP. Use `127.0.0.1:8080` to accept connections from this machine only. |
    | `CHAT_DOMAIN`                          | `localhost`                   | Domain for the HTTPS profile (see below).                                                    |
    | `CADDY_HTTP_PORT` / `CADDY_HTTPS_PORT` | `80` / `443`                  | Host ports for the HTTPS profile.                                                            |
    | `BACKUP_DIR`                           | `./backups`                   | Where backups are written and restored from.                                                 |
    | `CHAT_IMAGE`                           | `ghcr.io/<owner>/chat:latest` | Pin a version, for example `ghcr.io/<owner>/chat:1.4`.                                       |

3. Start it:

    ```sh
    docker compose up -d
    ```

    The first start generates a bootstrap configuration with random secrets, creates the database and runs the migrations. `docker compose ps` shows every service as `healthy` when it's ready.

4. Open `APP_URL` in your browser. You're sent to Setup, where you name the Instance and create the Owner account. Setup can only be done once. From then on, every option is a Setting in the Admin Panel at `/admin`.

## HTTPS

### With the built-in Caddy profile

The `https` profile adds a [Caddy](https://caddyserver.com) container that gets and renews a certificate from Let's Encrypt automatically and forwards all traffic, including WebSocket connections, to the stack.

Put this in `.env` before the **first** start:

```sh
CHAT_DOMAIN=chat.example.com
APP_URL=https://chat.example.com
HTTP_PORT=127.0.0.1:8080
```

Then start the stack with the profile:

```sh
docker compose --profile https up -d
```

Use `--profile https` with every later `up` too, or set `COMPOSE_PROFILES=https` in `.env` so you can leave it out. Caddy stores its certificates in the `caddy-data` volume.

With `CHAT_DOMAIN=localhost`, Caddy uses its own local certificate authority instead of Let's Encrypt. Browsers warn about it, but it's handy for trying things out.

### Behind your own reverse proxy

Without the profile, the stack serves plain HTTP on `HTTP_PORT`. Point your proxy at that port and pass everything through: pages, uploads and the WebSocket connection used for live delivery all go to the same address, and the stack routes them internally. Your proxy must:

- forward the `Host` header unchanged
- set `X-Forwarded-Proto` (and `X-Forwarded-For`) so Chat generates `https://` links
- allow the WebSocket upgrade (`Upgrade` and `Connection` headers) and keep idle connections open
- accept request bodies of 256 MB, the stack's own limit for one Message's files (`docker/php.ini`). With less, large uploads fail with 413 before Chat can explain why

Set `APP_URL` to the public `https://` address before the first start.

nginx:

```nginx
server {
    listen 443 ssl;
    server_name chat.example.com;
    # ssl_certificate ...; ssl_certificate_key ...;

    # The stack's own limit (docker/php.ini).
    client_max_body_size 256m;

    location / {
        proxy_pass http://127.0.0.1:8080;
        proxy_http_version 1.1;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection $connection_upgrade;
        proxy_read_timeout 1h;
    }
}

# In the http block:
map $http_upgrade $connection_upgrade {
    default upgrade;
    ''      close;
}
```

Caddy (it handles WebSockets and the forwarded headers on its own):

```caddyfile
chat.example.com {
    reverse_proxy 127.0.0.1:8080
}
```

Traefik, HAProxy and others work the same way: one HTTP backend, WebSocket upgrades allowed.

### Changing APP_URL later

`APP_URL` is copied into the bootstrap configuration on the first start only. To change it afterwards:

```sh
docker compose run --rm --no-deps --entrypoint sed init -i 's|^APP_URL=.*|APP_URL=https://chat.example.com|' /config/.env
docker compose up -d --force-recreate
```

## Upgrade

```sh
docker compose pull
docker compose up -d
```

Database migrations run automatically before the app starts. Read the release notes first, and take a backup before every upgrade. To move to a release that changed `docker-compose.yml`, download the new file from the release and run the same two commands.

## Locked out of two-factor authentication

A Member who lost both their authenticator app and their recovery codes can't log in, and an Owner in that position can't reach the Admin Panel either. Whoever runs the server can turn two-factor authentication off for them, by email address or username:

```sh
docker compose exec app php artisan members:reset-two-factor ada@example.com
```

The command asks for confirmation first. The Member then logs in with their password and can set up two-factor authentication again.

## Back up

```sh
docker compose run --rm backup
```

This writes a directory named after the current UTC time, such as `./backups/20261023-142500/`, containing:

- `database.sql.gz`: a consistent dump of the database, taken while Chat keeps running
- `attachments.tar.gz`: the Attachment volume (uploaded files, thumbnails and avatars)
- `config.tar.gz`: the bootstrap configuration, which contains the application key. Without it, encrypted data such as two-factor secrets can't be read. Keep backups somewhere safe.

The files belong to root. Copy the backup directory off the server, for example from a nightly cron job:

```cron
30 3 * * * cd /srv/chat && docker compose run --rm backup >> backups/backup.log 2>&1
```

Nothing in Redis needs backing up. It only holds sessions, cache and queued jobs.

## Restore

Restore into the same version of Chat that made the backup, then upgrade if you need to. This works on the original server or on a fresh one.

1. On a fresh server, follow **Install** up to and including `docker compose up -d`, but don't run Setup. Then put the backup directory into `./backups/`.
2. Stop everything except the database and Redis:

    ```sh
    docker compose stop app reverb queue scheduler nginx caddy
    ```

3. Restore, giving the backup's directory name:

    ```sh
    docker compose run --rm restore 20261023-142500
    ```

    This replaces the database and the Attachment volume, restores the bootstrap configuration (keeping this installation's database password), and empties Redis, so everyone has to log in again.

4. Start everything again (add `--profile https` if you use it):

    ```sh
    docker compose up -d
    ```

## Development

In a checkout of the repository, `docker-compose.override.yml` is loaded automatically and builds the image from source, so `docker compose up --build` runs your working copy. The `Makefile` wraps the usual steps: `make up`, `make down`, `make restart` (down, then up, so code changes are built in), `make up-fresh`, `make ps` and `make logs`. Run `make` to list them. Releases are published by pushing a `vX.Y.Z` tag. See `.github/workflows/release.yml`.

## License

Chat is licensed under the [GNU Affero General Public License v3.0](LICENSE). If you run a modified version for other people, you have to offer them its source code.
