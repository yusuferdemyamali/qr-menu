# Production — wildcard DNS, reverse proxy, HTTPS, cookies, upgrades

Checklist for exposing Menuvilla on a real domain. Topology: one app
image serving every host, one shared PostgreSQL database, Redis. No
per-tenant apps, databases or containers.

## 1. Wildcard DNS

1. Create an apex `A` record and a wildcard `*` `A` record pointing at the
   Dokploy origin. Do not create per-business records.
2. Remove conflicting `AAAA` records if IPv6 does not reach the origin.
3. Verify: `dig +short <BASE_DOMAIN>` and
   `dig +short sometenant.<BASE_DOMAIN>` both return the origin IP.

## 2. Reverse proxy and wildcard HTTPS

1. Configure the Traefik **DNS-01** certificate resolver with a narrowly
   scoped provider API token in the **Traefik service** (never in the app
   environment or image). Request both `BASE_DOMAIN` and `*.BASE_DOMAIN`.
   HTTP-01 cannot issue a wildcard.
2. Mount the ACME storage persistently in Traefik (file restricted to
   `0600`); restart/reload via the operator's documented procedure and
   verify issuance logs without exposing the token.
3. Set edge TLS to **Full (strict)**: the origin must serve a valid
   certificate for the apex and wildcard, not Traefik's default
   self-signed certificate. Edge HTTPS alone proves nothing about the
   proxy→origin leg.
4. The app's HTTPS router forwards the original host to the app; never
   replace host rules with an unrestricted catch-all. Deep subdomains must
   not route to the app.

## 3. Trusted proxies and hosts

- Set `TRUSTED_PROXIES` to the explicit controlled proxy IPs/CIDRs as a
  real container environment value. Inspect the actual proxy network; never
  copy an arbitrary private range and never use `*`.
- Keep the origin inaccessible to direct Internet clients. Probe it with
  `--resolve <host>:443:<ORIGIN_IP>` from an allowed administration
  source; an unrelated host with matching SNI must not receive a menu.
- Spoofed `X-Forwarded-Host` from untrusted sources is ignored; verify
  login-cookie separation across root/tenantA/tenantB.

## 4. Cookies and sessions

- `SESSION_DRIVER=database`, `SESSION_DOMAIN` empty (host-only enforced),
  `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`,
  `SESSION_SAME_SITE=lax`. Never share sessions via `.BASE_DOMAIN`.
- Prod cookies must show `Secure; HttpOnly; SameSite=Lax` with **no
  Domain** attribute. Do not capture session-cookie values in reports.

## 5. QR URLs

- Encoded address is always exactly
  `https://<immutable-slug>.<BASE_DOMAIN>/`, independent of incoming
  host/query/`APP_URL` scheme/port. Product, theme and page edits never
  require reprinting.
- Final acceptance: scan **both downloaded PNG and SVG on a real phone**
  and record the correct tenant HTTPS menu opening. Automated decoding
  (`zbarimg`, `rsvg-convert`) does not substitute for this gate.

## 6. Upgrades

Authoritative release procedure (reviewed release + backups + separate
deployment authorization; commands run on the trusted production host
with the protected production environment):

```sh
docker compose -f compose.selfhost.yaml config -q
docker compose -f compose.selfhost.yaml build app
docker compose -f compose.selfhost.yaml up -d postgres redis
# Back up PostgreSQL + private media and record the image digest first.
docker compose -f compose.selfhost.yaml run --rm app php artisan migrate --force
docker compose -f compose.selfhost.yaml up -d app
```

- Application startup prepares runtime caches only after environment
  injection; never bake a production key, domain or cached routes into
  the image. Never regenerate an existing installation's `APP_KEY`.
- Verify after release: base `/`, registration→tenant login, two tenant
  menus, owner/admin separation, inactive-503, private media, reset-email
  delivery, real PNG/SVG downloads. Container `/up` is liveness only.
- Never run `migrate:fresh`, `db:wipe`, automated down-migrations or
  `down -v` in production.

## 7. Rollback limits

1. Before every release record the last good immutable image digest,
   migration state, a PostgreSQL backup and a matching media recovery
   point; protect `APP_KEY` separately.
2. Application-only regression: reselect the last good image and redeploy
   the single app, preserving shared database/Redis/media volumes and the
   existing key. Check the old image supports the current schema first —
   an image rollback does not reverse migrations.
3. Incompatible schema/data changes: stop writes in a reviewed maintenance
   window and choose a forward fix or a coordinated database/media restore
   with explicit approval. Never auto-`migrate:rollback` or restore over
   live user data.
4. Recheck liveness, apex/two-tenant SSR, login/admin separation, media
   and inactive-503 after recovery. Restarting an unchanged image must not
   repeat migrations or regenerate keys.
