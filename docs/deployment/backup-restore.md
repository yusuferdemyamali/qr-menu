# Backup and restore

A recoverable Menuvilla installation needs a PostgreSQL snapshot, matching private media, and the installation's protected configuration. The repository contains a local rehearsal script. Recurring production backups, encryption, off-site copying, retention, and restore drills are operator responsibilities.

## Backup scope

| Item | Location | Recovery role |
| --- | --- | --- |
| PostgreSQL | The `postgres` container or equivalent managed instance | Tenant data, accounts, content, references to private objects, subscriptions, and session rows |
| Private media | Self-host `media` volume, Dokploy `qrmenu-media` volume, or private S3-compatible bucket | Uploaded objects addressed by database paths |
| Installation secrets | Self-host `secrets` volume and protected overrides, or Dokploy environment | Original `APP_KEY`, current credentials, and environment values |
| Release metadata | Operator release record | Running image digest, migration state, Compose project, protected configuration revision, and backup timestamp |

Compose prefixes the volume keys with its project name. Consult the actual deployment project name before selecting a volume. The self-host secrets volume may contain initial copies of the database and Redis passwords. Keep the current operator credentials and original key in your protected backup. [Self-host volumes](../../compose.selfhost.yaml), [Dokploy volumes](../../compose.dokploy.yaml), [key initialization](../../deploy/entrypoint.sh).

## Take a backup

Take database and media snapshots at the same recovery point. A PostgreSQL dump provides a consistent database snapshot. It cannot synchronize uploads with a separate storage archive. Pause writes or use a coordinated snapshot procedure when that consistency is required. Include the scheduler when quiescing writes.

This Bash example uses self-host with local private media. Define `BACKUP_DIR` as a restricted directory outside the checkout and `COMPOSE_PROJECT_NAME` as the actual project name. Add `--env-file` to the Compose command array if your installation uses one. Use encrypted storage and prevent shell tracing around secret operations.

```bash
set -euo pipefail
umask 077
: "${BACKUP_DIR:?Set a restricted backup directory outside the checkout}"
: "${COMPOSE_PROJECT_NAME:?Set the running Compose project name}"
compose=(docker compose -p "$COMPOSE_PROJECT_NAME" -f compose.selfhost.yaml)
stamp="$(date -u +%Y%m%dT%H%M%SZ)"
mkdir -p "$BACKUP_DIR/$stamp"

"${compose[@]}" exec -T postgres sh -c \
    'exec pg_dump -Fc --no-owner --no-privileges -U "$POSTGRES_USER" "$POSTGRES_DB"' \
    > "$BACKUP_DIR/$stamp/database.dump"

for volume in media secrets; do
    docker volume inspect "${COMPOSE_PROJECT_NAME}_$volume" >/dev/null
    docker run --rm -v "${COMPOSE_PROJECT_NAME}_$volume:/data:ro" \
        alpine tar -czf - -C /data . > "$BACKUP_DIR/$stamp/$volume.tar.gz"
done

(
    cd "$BACKUP_DIR/$stamp"
    sha256sum database.dump media.tar.gz secrets.tar.gz > SHA256SUMS
    sha256sum -c SHA256SUMS
)
```

For Dokploy, use `compose.dokploy.yaml` for the database dump and the project's `qrmenu-media` volume for local media. Save its protected environment separately. For R2, archive objects through the provider or backup tooling and keep an inventory of keys and versions at the corresponding database recovery point. Match private bucket permissions and paths during restoration. The application provides no object-store replication or backup job.

## Restore and verify

Restore the recorded image and matching database/media set to an isolated host or network. Leave the original stack available for investigation. For the self-host example below, define `BACKUP_SET` as the restricted archive directory, `SOURCE_PROJECT` as the original Compose project, `RECOVERY_PROJECT` as a new project name, and `RECOVERY_ENV_FILE` as a protected file containing the recovery configuration. Use an unused HTTP port, preserve the original app key, and make the recorded image available locally before creating containers.

```bash
set -euo pipefail
: "${BACKUP_SET:?Set the backup set directory}"
: "${SOURCE_PROJECT:?Set the original project name}"
: "${RECOVERY_PROJECT:?Set a new recovery project name}"
: "${RECOVERY_ENV_FILE:?Set the protected recovery environment file}"

test "$RECOVERY_PROJECT" != "$SOURCE_PROJECT"
test -d "$BACKUP_SET"
test -r "$RECOVERY_ENV_FILE"
(cd "$BACKUP_SET" && sha256sum -c SHA256SUMS)
test -z "$(docker ps -aq --filter "label=com.docker.compose.project=$RECOVERY_PROJECT")"
for volume in pgdata redisdata media secrets; do
    if docker volume inspect "${RECOVERY_PROJECT}_$volume" >/dev/null 2>&1; then
        printf 'Recovery volume already exists: %s\n' "${RECOVERY_PROJECT}_$volume" >&2
        exit 1
    fi
done

recovery=(docker compose -p "$RECOVERY_PROJECT" --env-file "$RECOVERY_ENV_FILE" -f compose.selfhost.yaml)
"${recovery[@]}" create --no-build
"${recovery[@]}" up -d --wait postgres
"${recovery[@]}" exec -T postgres sh -c \
    'exec pg_restore --exit-on-error --no-owner --no-privileges -U "$POSTGRES_USER" -d "$POSTGRES_DB"' \
    < "$BACKUP_SET/database.dump"

for volume in media secrets; do
    docker run --rm -i -v "${RECOVERY_PROJECT}_$volume:/data" \
        alpine tar -xzpf - -C /data < "$BACKUP_SET/$volume.tar.gz"
done

"${recovery[@]}" up -d --no-build
```

The last command starts self-host init, which loads the restored key and runs forward migrations before app start. For Dokploy, restore the protected environment and the private media volume or bucket separately, then follow the explicit [release procedure](production.md#release-and-migrations). Verify ownership and access to restored files as the runtime user.

Confirm `/up`, `/ready`, two tenant menus, owner/admin login separation, visibility controls, and representative uploaded media. Before traffic cutover, decide how to handle restored sessions, remember-me cookies, and reset tokens. After a compromise, revoke these credentials under a maintenance plan. For disaster recovery with an intact key, some pre-backup credentials can still be valid.

## Rehearsal and recovery limits

Run the [local rehearsal script](../../scripts/backup-restore-rehearsal.sh) against disposable development services.

```sh
TMPDIR=/tmp bash scripts/backup-restore-rehearsal.sh
```

Run after migrating the local source database. The script checks the configured source database name, restores to a new `qrmenu_restore_*` database and an empty directory, compares selected row counts and media checksums, and drops the database it created. The name guards do not verify infrastructure ownership. Keep `PG_CONTAINER` on the disposable local PostgreSQL instance and use a newly chosen temporary database name if the default is taken. The check covers local data and media. Rehearse the operator's actual secret and bucket recovery steps separately.

A logical dump recovers to its capture time. Point-in-time recovery requires a separate physical backup and WAL archiving policy. Redis cache can be rebuilt with the supplied synchronous queue configuration. If operators enable an external queue, include pending jobs in the recovery plan. Measure recovery time with representative data before agreeing to an RTO or RPO.
