# Troubleshooting — install, logs, health, ports, permissions, Safari

## Install failures

- `down -v` deleted my data: the `-v` flag removes named volumes
  (database + media + the secrets volume holding `APP_KEY`). This is
  unrecoverable without a backup — see
  `backup-restore.md`. Never use `down -v` to "fix" errors; use `down`
  (keeps volumes) or `stop`.
- Image build fails: confirm Docker Engine 24+ / Compose v2, then
  `docker compose -f compose.selfhost.yaml config -q` for syntax.
- `migrate --force` fails: check `DB_*` values reach both Compose and the
  app container, and that `postgres` is healthy first (`up -d postgres`,
  then migrate, then `up -d app`).
- Permission denied on media: the app writes the media volume as its
  runtime user; host bind-mounts with wrong ownership break uploads.
  Prefer named volumes.

## Logs and health

```sh
docker compose -f compose.selfhost.yaml logs --tail=100 app
docker compose -f compose.selfhost.yaml logs --tail=100 postgres
docker compose -f compose.selfhost.yaml ps
curl --fail http://127.0.0.1:8000/up
```

`/up` is liveness only — it does not prove database/R2/SMTP health or
application behavior. For dependency-aware readiness use `/ready`
(same valid-Host requirement; JSON payload, no secrets):

```sh
curl -s -H "Host: $BASE_DOMAIN" http://127.0.0.1:8000/ready
# {"status":"ready","database":"up","cache":"up"|"degraded"|"disabled"}
```

`/ready` returns 503 (`not_ready`, `database: down`) when PostgreSQL is
unreachable. Probe it on the **base domain** (as above): on a tenant
host a dead database fails tenant resolution first, which still answers
503 (localized HTML) but without the JSON payload. Redis loss alone
stays `ready` with `cache: degraded`:
throttles and sessions are database-backed, so the app keeps serving
(with slower rendition fallback). For full release verification see
`production.md` §6.

## Ports

- Local HTTP is `127.0.0.1:8000`. If the port is taken, change the host
  mapping in `compose.selfhost.yaml` — do not touch the QR URL contract.
- Never publish database (`5432`) or Redis (`6379`) ports in production.
- Production serves 80/443 on the reverse proxy only; the origin stays
  unreachable from the Internet (see `production.md`).

## Login cookie dropped over local HTTP

If login never sticks on `http://*.qrmenu.localhost:8000`, check
`SESSION_SECURE_COOKIE`: it **must be `false` (or blank) over local
HTTP**, otherwise browsers silently drop the cookie. Blank means Secure
in production and plain otherwise — production stays Secure even with an
explicit `false`. See `configuration.md`.

## Local QR codes and the no-port contract

QR codes always encode `https://{slug}.{base}/` with **no port** — this
is the `QrCodeTarget` contract and must not be "fixed" by adding a port
in code. Consequence for LAN/local testing: a phone cannot open the
scanned URL until real DNS + HTTPS exist for the base domain. Scan local
codes only to verify the encoded string.

## Safari/macOS does not resolve wildcard `*.localhost`

Safari (and macOS resolvers generally) do not resolve wildcard
`*.localhost` subdomains. Use **Chrome, Edge or Firefox** for local
subdomain testing, or add per-tenant hosts entries as a fallback:

```
127.0.0.1 qrmenu.localhost demo-bistro.qrmenu.localhost <your-slug>.qrmenu.localhost
```

Add one line per tenant slug you test. This is a platform limitation,
not an app bug — do not change DNS or code for it.
