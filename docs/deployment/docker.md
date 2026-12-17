# Docker — requirements, install, quick start

English operator doc for running Menuvilla with Docker/Compose. This is the
self-host path (single app image, one shared PostgreSQL database, Redis).
For every variable, see `configuration.md`. For going live, read
`production.md` first.

> Convention note: the Compose file, image name and env template below are
> the agreed self-host names. If your checkout uses different names,
> substitute them 1:1 — the topology and commands are unchanged.

| Name | Value |
| --- | --- |
| Compose file | `compose.selfhost.yaml` |
| Image | `ghcr.io/yusuferdemyamali/qr-menu` |
| Env template | `.env.docker.example` |
| Default base domain (local) | `qrmenu.localhost` |
| Local HTTP | `127.0.0.1:8000` |

## Requirements

- 64-bit Linux with Docker Engine 24+ and Compose v2 (or Docker Desktop
  with the same versions).
- 2 GB RAM minimum for app + PostgreSQL + Redis.
- Ports: `8000` free for local HTTP (production uses 80/443 on the reverse
  proxy, see `production.md`).
- DNS that resolves `*.qrmenu.localhost` to loopback for the local quick
  start. Most Linux resolvers do this via `dnsmasq`/systemd, but
  **Safari/macOS does NOT resolve wildcard `*.localhost`** — see
  `troubleshooting.md` (use Chrome/Edge/Firefox, or add per-tenant hosts
  entries as a fallback).

## Install from source (build the image yourself)

```sh
cp .env.docker.example .env.docker
# Edit .env.docker: at minimum set APP_KEY (see configuration.md),
# BASE_DOMAIN and the database/Redis passwords.
docker compose -f compose.selfhost.yaml build app
docker compose -f compose.selfhost.yaml up -d postgres redis
docker compose -f compose.selfhost.yaml run --rm app php artisan migrate --force
docker compose -f compose.selfhost.yaml up -d app
```

## Install from the prebuilt image (no source checkout)

```sh
cp .env.docker.example .env.docker
# Edit .env.docker as above.
docker compose -f compose.selfhost.yaml pull app
docker compose -f compose.selfhost.yaml up -d postgres redis
docker compose -f compose.selfhost.yaml run --rm app php artisan migrate --force
docker compose -f compose.selfhost.yaml up -d app
```

## Quick start (local demo)

```sh
docker compose -f compose.selfhost.yaml up -d
# One-time demo content (opt-in, idempotent, never auto-runs):
docker compose -f compose.selfhost.yaml exec app php artisan menuvilla:demo
```

Then open (replace `demo-bistro` with any registered slug):

- Public demo menu: `http://demo-bistro.qrmenu.localhost:8000/`
- Management panel: `http://demo-bistro.qrmenu.localhost:8000/yonetim`
- Registration: `http://qrmenu.localhost:8000/kayit`
- Platform admin: `http://qrmenu.localhost:8000/admin` (create the admin
  first: `docker compose -f compose.selfhost.yaml exec app php artisan
  platform:admin:create admin@example.com`)

Local QR codes encode `https://{slug}.{base}/` with **no port** by contract
(see `troubleshooting.md`): a phone cannot open the local URL until DNS +
HTTPS exist for the base domain. Scan locally only to check the encoded
string, not to open the menu.

## Stopping and deleting

- Stop (keeps data): `docker compose -f compose.selfhost.yaml down`
- **Deletes ALL database + media + secrets (`APP_KEY`) data:**
  `docker compose -f compose.selfhost.yaml down -v` removes all named
  volumes (pgdata, media, secrets, redisdata). Never run this to "fix"
  an error — see `troubleshooting.md` and `backup-restore.md` first.
