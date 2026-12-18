# Production deployment

The [Dokploy Compose file](../../compose.dokploy.yaml) describes a production topology behind an existing Traefik installation. Cloudflare DNS and edge TLS, an origin certificate, SMTP, and optional R2 must be provisioned by the operator. This guide describes the repository configuration. Live DNS, edge and origin HTTPS, external mail, object storage, and phone QR opening require evidence from the target environment.

## Deployment architecture

```mermaid
flowchart LR
    Browser["Visitor or operator browser"]
    Edge["Cloudflare DNS and optional HTTPS proxy"]
    subgraph Origin["Dokploy host"]
        Proxy["Traefik on web and websecure"]
        subgraph Net["External Dokploy network"]
            App["Laravel HTTP container<br/>FrankenPHP :8080"]
        end
        subgraph Private["Private Compose network"]
            Scheduler["Scheduler container<br/>Same Laravel image"]
            DB[("PostgreSQL 18")]
            Redis[("Redis 7")]
        end
        Volume[("Private media volume")]
    end
    R2[("Private R2 bucket, optional")]
    SMTP["SMTP transport, optional"]
    Browser -->|"HTTPS via proxied DNS"| Edge
    Edge -->|"HTTPS with origin validation"| Proxy
    Proxy -->|"HTTP with original host"| App
    App -->|"SQL and sessions"| DB
    App -->|"Cache"| Redis
    Scheduler -->|"Lifecycle and cache pruning"| DB
    App -->|"Local disk option"| Volume
    App -->|"S3 API option"| R2
    App -->|"Password reset mail"| SMTP
```

With Cloudflare proxying enabled, TLS terminates at the edge and again at Traefik. The app is attached to both the private data network and Dokploy's external proxy network. With DNS-only Cloudflare records, browsers connect directly to Traefik.

## DNS, routing, and TLS

1. Create apex and wildcard DNS records for the origin. Remove stale IPv6 records if the origin has no matching IPv6 listener. With proxied records, a public DNS lookup returns Cloudflare addresses. Verify the origin record targets in the provider configuration.
2. Configure Traefik's `web` and `websecure` entry points and an ACME DNS-01 resolver for the apex and single-label wildcard. Persist ACME state with restricted permissions, and provide a scoped DNS API token to Traefik. The checked-in router labels use the v3 wildcard `Host` matcher. Confirm support on the installed Traefik release. [Traefik routing rules](https://doc.traefik.io/traefik/reference/routing-configuration/http/routing/rules-and-priority/), [ACME configuration](https://doc.traefik.io/traefik/reference/install-configuration/tls/certificate-resolvers/acme/).
3. When proxying through Cloudflare, select **Full (strict)** and verify the edge and origin certificates for the apex and a tenant hostname. Check edge certificate coverage separately, especially when `BASE_DOMAIN` is below the Cloudflare zone apex. Preserve the original host through the proxy chain. [Cloudflare Full (strict)](https://developers.cloudflare.com/ssl/origin-configuration/ssl-modes/full-strict/).
4. Restrict access to the origin as appropriate for your edge design. Set `TRUSTED_PROXIES` to controlled proxy IPs or CIDRs as a real container environment variable. Verify forwarded headers are accepted only through the trusted chain. Keep management, media, and cookie-dependent routes out of shared edge caches.

## Prepare the environment

- Supply `APP_KEY`, `BASE_DOMAIN`, `DB_PASSWORD`, `REDIS_PASSWORD`, `TRUSTED_PROXIES`, and `TLS_RESOLVER` through the protected Dokploy configuration. Keep the same key and Compose project identity across releases. The [configuration reference](configuration.md) covers DNS, cookies, mail, and storage settings.
- Keep PostgreSQL and Redis on the private network. The application stores sessions and rate limit counters in PostgreSQL, and uses Redis as the general cache store. Persist the database and media volumes.
- Use the private local disk or `BUSINESS_MEDIA_DISK=s3` with a private R2 bucket and scoped object access. The app serves media through tenant-aware routes in both cases. Configure an authenticated mail transport to deliver password reset links.

## Release and migrations

Build from the checked-in source or select a published immutable image. The [Dockerfile](../../Dockerfile) builds assets before runtime. In Dokploy, use the repository Compose file and the same protected environment for the migration command and application services. A source-build release sequence is shown below.

```sh
docker compose -f compose.dokploy.yaml config --quiet
docker compose -f compose.dokploy.yaml build app scheduler
docker compose -f compose.dokploy.yaml up -d --wait postgres redis
# Record the current release and back up PostgreSQL and private media.
docker compose -f compose.dokploy.yaml run --rm app php artisan migrate --force
docker compose -f compose.dokploy.yaml up -d --no-build app scheduler
```

For a registry release, set `APP_IMAGE` to its digest, pull the image first, and omit the build step. Ensure the managed deploy uses that image for both app and scheduler. Dokploy migrations are explicit. The [self-host stack](docker.md#startup-networking-and-data) uses its one-shot init service for migrations.

Run one scheduler instance. The scheduler invokes subscription lifecycle processing every five minutes with database-backed locks and cache pruning hourly. Both full-stack Compose files use the synchronous queue and define no separate worker. [Schedule](../../routes/console.php), [Dokploy services](../../compose.dokploy.yaml).

The scheduler also inherits the application image's HTTP health check. Since its command runs no HTTP listener, a scheduler health status can be misleading. Validate scheduler logs and the effects of its scheduled work separately. [Image health check](../../Dockerfile).

## Deployment verification

- Check `/up` for liveness and base-domain `/ready` for PostgreSQL and cache state. `/ready` returns 503 if PostgreSQL is unavailable. A configurable Redis cache can report degraded while readiness remains 200. [Probe implementation](../../bootstrap/app.php).
- Verify apex and two registered tenant hosts with TLS validation enabled. Check the origin certificate from an authorized source separately. An unknown or unrelated host must never receive a tenant menu.
- Check tenant login, platform admin separation, host-only Secure and HttpOnly session cookies, and a neutral 503 for an inactive tenant. Verify a public image, a hidden media case, SMTP delivery, and scheduler execution.
- Download both PNG and SVG and open the encoded tenant HTTPS menu via a real phone before claiming the live QR gate. The encoder always emits `https://<slug>.<BASE_DOMAIN>/` without a port. [QR target](../../app/Modules/QrCode/QrCodeTarget.php), [project verification record](../phase-execution-report.md).

For the edge and origin certificate checks, supply `BASE_DOMAIN`, `TENANT_SLUG`, and `ORIGIN_IP` in an approved operator shell. Run the origin check from an authorized source. If the origin uses Cloudflare Origin CA, supply the corresponding CA trust file with `--cacert`.

```sh
tenant_host="$TENANT_SLUG.$BASE_DOMAIN"
dig +short "$BASE_DOMAIN"
dig +short "$tenant_host"
curl --fail --silent --show-error --head "https://$BASE_DOMAIN/"
curl --fail --silent --show-error --head "https://$tenant_host/"
curl --resolve "$BASE_DOMAIN:443:$ORIGIN_IP" --fail --silent --show-error --head "https://$BASE_DOMAIN/"
curl --resolve "$tenant_host:443:$ORIGIN_IP" --fail --silent --show-error --head "https://$tenant_host/"
```

## Rollback

Record the previous immutable image, migration state, and a matching database/media recovery point before rollout. Roll back the app and scheduler together only when the previous image supports the current schema. Replacing an image leaves migrations in place. For incompatible schema or data changes, stop writes and choose a forward fix or a coordinated restore to a clean environment. See [backup and restore](backup-restore.md).
