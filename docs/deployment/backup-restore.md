# Backup and restore — database, media, env, secrets

What to back up, how, and a verified restore procedure. Keep database
dumps, the media volume, `APP_KEY` and the environment file together
under a restricted backup policy — losing `APP_KEY` invalidates sessions
and encrypted cookies even with a perfect data restore.

A runnable rehearsal of this procedure lives in
`scripts/backup-restore-rehearsal.sh` (see "Rehearsal" below). Run it on
every release train and after upgrades; it restores into a guarded
temporary database and deletes it afterwards.

## What to back up

| Item | Source | How often |
| --- | --- | --- |
| PostgreSQL | `postgres` service (`pg_dump`, see below) | Before every release + scheduled (daily min) |
| Private media | app media volume (`local` disk) or the private R2 bucket (`s3`) | Same schedule as the database (matching recovery point) |
| `APP_KEY` + installation secrets | self-hosted: the **`secrets` volume**; Dokploy: operator env | On every change; separate protected copy |
| Image digest + migration state | release record | Every release |

Volume names are project-prefixed by Compose. For
`compose.selfhost.yaml` (default project `qrmenu-selfhost`, override
with `COMPOSE_PROJECT_NAME`):

| Compose volume key | Actual name | Contents |
| --- | --- | --- |
| `pgdata` | `<project>_pgdata` | PostgreSQL data (prefer logical `pg_dump` backups) |
| `media` | `<project>_media` | Private media (`storage/app/private`) |
| `secrets` | `<project>_secrets` | `APP_KEY`, `DB_PASSWORD`, `REDIS_PASSWORD` (0600, written by `selfhost-init`) |
| `redisdata` | `<project>_redisdata` | Redis AOF (volatile cache; see "What is NOT covered") |

For `compose.dokploy.yaml` the volume names are fixed:
`qrmenu-pgdata`, `qrmenu-media`, `qrmenu-redisdata` — and there is **no
secrets volume**: `APP_KEY` comes from Dokploy's protected environment.
Back that value up separately.

**Warning:** `docker compose -f compose.selfhost.yaml down -v` deletes
**all four** named volumes above — database, media, the `secrets`
volume holding your only copy of a generated `APP_KEY`, and Redis data.
Never use it for troubleshooting. See `troubleshooting.md`.

## Backup example (self-hosted / Dokploy)

Commands are environment-parametric; defaults match the compose files.

```sh
export DB_USERNAME="${DB_USERNAME:-qrmenu}"
export DB_NAME="${DB_NAME:-qrmenu}"
STAMP="$(date +%F)"
COMPOSE="docker compose -f compose.selfhost.yaml"   # add --env-file .env.docker as used for your install

# 1. Database dump + sidecar checksum (from the trusted production host):
$COMPOSE exec -T postgres \
  pg_dump -U "$DB_USERNAME" --no-owner --no-privileges "$DB_NAME" \
  > "backup-$STAMP.sql"
sha256sum "backup-$STAMP.sql" > "backup-$STAMP.sql.sha256"
sha256sum -c "backup-$STAMP.sql.sha256"   # must pass before you trust it

# 2. Media volume (local disk). Volume key is `media` (NOT `app-media`):
PROJECT="${COMPOSE_PROJECT_NAME:-qrmenu-selfhost}"
docker run --rm \
  -v "${PROJECT}_media:/data:ro" \
  -v "$(pwd)":/backup \
  alpine tar -czf "/backup/media-$STAMP.tar.gz" -C /data .
sha256sum "media-$STAMP.tar.gz" > "media-$STAMP.tar.gz.sha256"

# 3. Installation secrets volume (self-hosted only). This is the ONLY
#    place a generated APP_KEY exists — back it up restricted (0600),
#    never into the repo, tickets or chat, and never print its contents:
docker run --rm \
  -v "${PROJECT}_secrets:/data:ro" \
  -v "$(pwd)":/backup \
  alpine tar -czf "/backup/secrets-$STAMP.tar.gz" -C /data .

# 4. Dokploy only (instead of step 3): export the protected environment
#    (APP_KEY, BASE_DOMAIN, DB_*, REDIS_PASSWORD…) to restricted storage
#    via Dokploy's Environment settings — do not paste values into logs.

# 5. Record the release facts with the backup set:
#    image digest, `php artisan migrate:status`, dump/media recovery point.
```

For `s3`/R2 media, use the provider's versioned-bucket backup instead of
step 2, and record the bucket + recovery point with the database dump.

Store the whole set (dump + media + secrets/env + checksums) encrypted
at rest, access-restricted (0600), and copy it **off-host** on your
retention schedule. A backup that lives only on the production host is
not a backup.

## Restore example

```sh
export DB_USERNAME="${DB_USERNAME:-qrmenu}"
export DB_NAME="${DB_NAME:-qrmenu}"
COMPOSE="docker compose -f compose.selfhost.yaml"

sha256sum -c "backup-2026-01-01.sql.sha256"     # refuse to restore on mismatch
sha256sum -c "media-2026-01-01.tar.gz.sha256"
sha256sum -c "secrets-2026-01-01.tar.gz.sha256" # self-hosted

# 1. Stop everything that writes (app AND scheduler AND init):
$COMPOSE stop app scheduler init

# 2. Bootstrap a brand-new cluster if needed. On a FRESH PostgreSQL
#    (empty pgdata volume) the role/database do not exist yet — the
#    compose `postgres` service creates them from POSTGRES_* on first
#    boot, so start it and wait for healthy before restoring:
$COMPOSE up -d postgres

# 3. Restore the database (empty database; ON_ERROR_STOP fails loudly):
cat "backup-2026-01-01.sql" | $COMPOSE exec -T postgres \
  psql -U "$DB_USERNAME" -d "$DB_NAME" -v ON_ERROR_STOP=1

# 4. Restore media into an EMPTY volume (never merge over live media):
PROJECT="${COMPOSE_PROJECT_NAME:-qrmenu-selfhost}"
docker run --rm \
  -v "${PROJECT}_media:/data" \
  -v "$(pwd)":/backup \
  alpine tar -xzf /backup/media-2026-01-01.tar.gz -C /data

# 5. Self-hosted: restore the secrets volume BEFORE first app start, so
#    `selfhost-init` sees the original APP_KEY (APP_KEY continuity is
#    what keeps existing sessions/encrypted cookies valid):
docker run --rm \
  -v "${PROJECT}_secrets:/data" \
  -v "$(pwd)":/backup \
  alpine tar -xzf /backup/secrets-2026-01-01.tar.gz -C /data

# 6. Supply the SAME env/APP_KEY, start, verify:
$COMPOSE up -d app
$COMPOSE exec app php artisan migrate --force  # no-op if current
curl --fail -I "https://<BASE_DOMAIN>/"
curl --fail -I "https://demo-bistro.<BASE_DOMAIN>/"
```

Verification after restore: base `/` 200, an active tenant menu 200,
unknown slug 404, inactive tenant 503, owner login on the tenant host,
platform admin on the base host, one private media file reachable,
`APP_KEY`-dependent cookies working. A `/up` 200 alone is not proof —
`/up` is liveness only; use `/ready` (see `production.md`) for
dependency-aware readiness.

**Post-restore session decision.** A restore also brings back `sessions`
rows and remember tokens, so pre-backup cookies stay valid until expiry.
After a real incident/compromise restore, force re-authentication in a
maintenance window (this logs out every owner and admin):

```sql
DELETE FROM sessions;
DELETE FROM password_reset_tokens;
UPDATE users SET remember_token = NULL;
```

On a like-for-like disaster recovery (no compromise suspected) you may
skip this to keep users signed in — decide deliberately, not by default.

## Rehearsal

```sh
flock -x /tmp/opencode/phase-04b-locks/heavy.lock \
  scripts/backup-restore-rehearsal.sh
```

The script dumps a disposable dev/test database + the local media tree,
restores into a fresh `qrmenu_restore_*` database and an empty
directory, compares tenant/user/category/product/page counts and media
SHA-256 checksums, and cleans up. It refuses production-shaped targets,
refuses a `RESTORE_DB` that already exists, only drops the database it
created in this run, and never prints `APP_KEY`.

Last recorded run (Phase 04B integration, 2026-12-17, dev-scale
dataset): dump **293,029 bytes in 193 ms**, restore **426 ms**, counts
`12|14|12|18|4` (tenants|users|categories|products|pages) matched,
media checksums byte-identical. These numbers are **synthetic/dev
scale** — production-sized dump/restore time, disk and lock impact are
NOT VERIFIED here. Repeat the rehearsal on staging with realistic data
before relying on any RTO/RPO.

## Rollback note

Rollback = redeploy the previous immutable image digest (recorded with
the backup set). Migrations are forward-only at runtime: never run
`migrate:fresh`, `db:wipe` or automated down-migrations to roll back.
If a migration changed data incompatibly, restore the pre-release
backup set above instead. See `production.md`.

## What is NOT covered

- Point-in-time recovery between dumps (add WAL archiving if you need
  it — currently operator-run dumps only).
- Redis contents: `QUEUE_CONNECTION=sync` in production composes and
  the cache is used for renditions/locks only, so an empty Redis after
  restore is expected and safe. If you reconfigure a Redis-backed queue,
  pending jobs are NOT in this backup set — do not do that silently.
- Already-downloaded visitor files: revoked/hidden content cannot be
  pulled back from devices.
- Cross-region copies: replicate the restricted backup set off-host if
  your policy requires it.
