# Configuration — every environment variable

All variables below. Columns: required?, default/how generated, local vs
prod, secret? "Secret" means: never commit, never log, never paste into
tickets — supply via a protected environment file or the platform's
secret store.

Conventions used here: Compose file `compose.selfhost.yaml`, image
`ghcr.io/yusuferdemyamali/qr-menu`, env template `.env.docker.example`,
`BASE_DOMAIN` default `qrmenu.localhost`, local HTTP `127.0.0.1:8000`.

## Identity and URLs

| Variable | Required? | Default / how generated | Local vs prod | Secret? |
| --- | --- | --- | --- | --- |
| `APP_NAME` | No | `QR Menu` | Same | No |
| `APP_ENV` | Yes | `local` locally; `production` in prod | Differs | No |
| `APP_KEY` | Yes | Generate once: `php artisan key:generate --show` from a trusted shell, store privately | Same value everywhere per install; **never regenerate** for an existing install (invalidates sessions/cookies) | **Yes** |
| `APP_DEBUG` | Yes | `true` local; `false` prod | Differs | No |
| `APP_URL` | Yes | `http://qrmenu.localhost:8000` local; `https://<BASE_DOMAIN>` prod (scheme + no port in prod) | Differs | No |
| `BASE_DOMAIN` | Yes | `qrmenu.localhost` local; real apex domain in prod. Host resolution source of truth — never a client input | Differs | No |

## Database (shared PostgreSQL, single schema)

| Variable | Required? | Default / how generated | Local vs prod | Secret? |
| --- | --- | --- | --- | --- |
| `DB_CONNECTION` | Yes | `pgsql` (only supported value) | Same | No |
| `DB_HOST` | Yes | `127.0.0.1` local; internal `postgres` service name in Compose | Differs | No |
| `DB_PORT` | Yes | `55432` local; `5432` internal in Compose | Differs | No |
| `DB_DATABASE` | Yes | `qrmenu_dev` local dev; Compose operator input for prod (default `qrmenu`) | Differs | No |
| `DB_USERNAME` | Yes | `qrmenu` | Same name OK | No |
| `DB_PASSWORD` | Yes | `qrmenu` local-only; **strong unique password** in prod | Differs | **Yes** |

Never substitute SQLite. Never publish the database port in production.

## Redis

| Variable | Required? | Default / how generated | Local vs prod | Secret? |
| --- | --- | --- | --- | --- |
| `REDIS_CLIENT` | Yes | `predis` (phpredis extension not required) | Same | No |
| `REDIS_HOST` | Yes | `127.0.0.1` local; internal `redis` in Compose | Differs | No |
| `REDIS_PORT` | Yes | `56379` local; `6379` internal in Compose | Differs | No |
| `REDIS_PASSWORD` | Prod yes | `null` local; strong unique password in prod | Differs | **Yes** |
| `CACHE_STORE` | Yes | `redis` | Same | No |
| `QUEUE_CONNECTION` | Yes | `redis` local / `sync` prod image default — no worker runs; jobs stay trivial | Reviewed per deploy | No |

## Sessions and cookies

| Variable | Required? | Default / how generated | Local vs prod | Secret? |
| --- | --- | --- | --- | --- |
| `SESSION_DRIVER` | Yes | `database` | Same | No |
| `SESSION_DOMAIN` | No | Empty/null = host-only (enforced in code even if misconfigured) — never share via `.BASE_DOMAIN` | Same | No |
| `SESSION_SECURE_COOKIE` | No | Blank = Secure in production, plain otherwise. **Must be `false` (or blank) over local HTTP**, otherwise browsers drop the login cookie | Differs effectively | No |
| `SESSION_HTTP_ONLY` | No | `true` | Same | No |
| `SESSION_SAME_SITE` | No | `lax` | Same | No |

## Reverse proxy trust

| Variable | Required? | Default / how generated | Local vs prod | Secret? |
| --- | --- | --- | --- | --- |
| `TRUSTED_PROXIES` | Prod yes | Empty (trust none) local; explicit controlled reverse-proxy IPs/CIDRs in prod, as a real container environment value. `*` is never honored | Differs | No |

## TLS / Compose wiring (production)

| Variable | Required? | Default / how generated | Local vs prod | Secret? |
| --- | --- | --- | --- | --- |
| `TLS_RESOLVER` | Prod yes | Name of the existing Traefik DNS-01 resolver | Prod only | No |
| `DOKPLOY_NETWORK` | Prod yes | External proxy network (default `dokploy-network`) | Prod only | No |
| `COMPOSE_PROJECT_NAME` | Prod yes | Stable unique project name — preserve across releases so volumes are reused | Prod only | No |
| `APP_IMAGE` | Prod yes | Release image tag/digest | Prod only | No |

## Media storage

| Variable | Required? | Default / how generated | Local vs prod | Secret? |
| --- | --- | --- | --- | --- |
| `BUSINESS_MEDIA_DISK` | Yes | `local`; or `s3` for private R2 bucket | Reviewed per deploy | No |
| `AWS_ACCESS_KEY_ID` | If `s3` | Empty local | Prod only | **Yes** |
| `AWS_SECRET_ACCESS_KEY` | If `s3` | Empty local | Prod only | **Yes** |
| `AWS_DEFAULT_REGION` | If `s3` | `auto` | Prod only | No |
| `AWS_BUCKET` | If `s3` | Empty local; private bucket, no public access, no `storage:link` | Prod only | No |
| `AWS_ENDPOINT` | If `s3` | Empty local; R2 endpoint | Prod only | No |
| `AWS_USE_PATH_STYLE_ENDPOINT` | If `s3` | `false` unless the endpoint requires path-style | Prod only | No |

## Mail

| Variable | Required? | Default / how generated | Local vs prod | Secret? |
| --- | --- | --- | --- | --- |
| `MAIL_MAILER` | Yes | `array` local (intentionally non-delivering — keeps reset links out of logs); real authenticated SMTP in prod | Differs | No |
| `MAIL_SCHEME` | Prod yes | Provider's scheme (`smtp` with STARTTLS or `smtps`) + matching port | Prod only | No |
| `MAIL_HOST/PORT/USERNAME/PASSWORD` | Prod yes | Empty/`null` local | Prod only | Password **yes** |
| `MAIL_FROM_ADDRESS/NAME` | Prod yes | `hello@example.com` / app name | Differs | No |

Never use the `log` mailer with real credentials/reset tokens.

## Logging and misc

| Variable | Required? | Default / how generated | Local vs prod | Secret? |
| --- | --- | --- | --- | --- |
| `LOG_CHANNEL` | No | `stack` local; `stderr` prod | Differs | No |
| `LOG_LEVEL` | No | `debug` local; `warning`/`error` prod | Differs | No |
| `SUBSCRIPTION_ACTIVATION_MODE` | No | `disabled`; `simulated` only for test activation (no real payment) | Reviewed per deploy | No |

## Local-only values (never reuse in production)

`DB_PASSWORD=qrmenu`, `REDIS_PASSWORD=null`, `MAIL_MAILER=array`,
`APP_DEBUG=true`, `SESSION_SECURE_COOKIE` blank over HTTP. See
`.env.docker.example` for the full template.
