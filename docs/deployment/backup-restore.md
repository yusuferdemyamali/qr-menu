# Backup and restore — database, media, env, secrets

What to back up, how, and a verified restore example. Keep database
dumps, the media volume, `APP_KEY` and the environment file together
under a restricted backup policy — losing `APP_KEY` invalidates sessions
and encrypted cookies even with a perfect data restore.

## What to back up

| Item | Source | How often |
| --- | --- | --- |
| PostgreSQL | `postgres` service / named volume | Before every release + scheduled (daily min) |
| Private media | app media volume (`local` disk) or the private R2 bucket (`s3`) | Same schedule as the database (matching recovery point) |
| `APP_KEY` + env/secrets | protected environment file / secret store | On every change; separate protected copy |
| Image digest + migration state | release record | Every release |

**Warning:** `docker compose -f compose.selfhost.yaml down -v` deletes
named volumes — database and media are gone. Never use it for
troubleshooting. See `troubleshooting.md`.

## Backup example

```sh
# 1. Database dump (from the trusted production host):
docker compose -f compose.selfhost.yaml exec -T postgres \
  pg_dump -U qrmenu qrmenu > "backup-$(date +%F).sql"

# 2. Media volume (local disk). Find the volume name first:
docker volume ls | grep -i media
docker run --rm \
  -v <project>_app-media:/data:ro \
  -v "$(pwd)":/backup \
  alpine tar -czf "/backup/media-$(date +%F).tar.gz" -C /data .

# 3. Secrets: copy the protected env file to restricted storage
# (never into the repo, tickets or chat):
cp .env.docker /restricted/backups/env.docker."$(date +%F)"
```

For `s3`/R2 media, use the provider's versioned-bucket backup instead of
step 2, and record the bucket + recovery point with the database dump.

## Verified restore example

Practised on an isolated staging host (empty volumes, same
`compose.selfhost.yaml`, same image digest), then checked:

```sh
# 1. Stop the app, keep the containers defined:
docker compose -f compose.selfhost.yaml stop app

# 2. Restore the database into a FRESH volume:
cat "backup-2026-01-01.sql" | docker compose -f compose.selfhost.yaml exec -T postgres \
  psql -U qrmenu -d qrmenu

# 3. Restore media over an empty volume:
docker run --rm \
  -v <project>_app-media:/data \
  -v "$(pwd)":/backup \
  alpine tar -xzf /backup/media-2026-01-01.tar.gz -C /data

# 4. Supply the SAME APP_KEY + env, start, verify:
docker compose -f compose.selfhost.yaml up -d app
docker compose -f compose.selfhost.yaml exec app php artisan migrate --force  # no-op if current
curl --fail -I "https://<BASE_DOMAIN>/"
curl --fail -I "https://demo-bistro.<BASE_DOMAIN>/"
```

Verification after restore: base `/` 200, an active tenant menu 200,
unknown slug 404, inactive tenant 503, owner login on the tenant host,
platform admin on the base host, one private media file reachable,
`APP_KEY`-dependent cookies working (login persists). A `/up` 200 alone
is not proof.

## What is NOT covered

- Point-in-time recovery between dumps (add WAL archiving if you need
  it — currently operator-run dumps only).
- Already-downloaded visitor files: revoked/hidden content cannot be
  pulled back from devices.
- Cross-region copies: replicate the restricted backup set off-host if
  your policy requires it.
