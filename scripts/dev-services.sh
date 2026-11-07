#!/usr/bin/env bash
# Local dev service bootstrap (rootless Podman, idempotent).
#
# Ensures qrmenu-dev-pg (postgres:18 on 127.0.0.1:55432) and
# qrmenu-dev-redis (redis:7-alpine on 127.0.0.1:56379) exist, are running,
# and that the qrmenu_test database exists (created only if absent).
# Never deletes containers/volumes and never touches user data
# (no DROP, no migrate:fresh, no rollback).
#
# Reproducible bootstrap:
#   bash scripts/dev-services.sh
#   composer install
#   ... (see phase report for the remaining explicit safe steps)
#
# `compose.yaml` remains an optional, unrun alternative.

set -euo pipefail

PG_CONTAINER="qrmenu-dev-pg"
REDIS_CONTAINER="qrmenu-dev-redis"
PG_VOLUME="qrmenu-dev-pgdata"
REDIS_VOLUME="qrmenu-dev-redisdata"
PG_IMAGE="docker.io/library/postgres:18"
REDIS_IMAGE="docker.io/library/redis:7-alpine"
PG_PORT="55432"
REDIS_PORT="56379"
PG_USER="qrmenu"
PG_DEV_DB="qrmenu_dev"
PG_TEST_DB="qrmenu_test"
MAX_WAIT=30

fail() {
    echo "dev-services: ERROR: $1" >&2
    exit 1
}

command -v podman >/dev/null 2>&1 || fail "podman is required but not found on PATH."

ensure_volume() {
    local volume="$1"
    if podman volume exists "$volume" >/dev/null 2>&1; then
        echo "dev-services: volume $volume exists."
    else
        podman volume create "$volume" >/dev/null \
            || fail "could not create volume $volume."
        echo "dev-services: volume $volume created."
    fi
}

# Refuse if an unrelated container already publishes the expected host port.
refuse_port_conflict() {
    local port="$1"
    local expected="$2"
    local publisher
    publisher="$(podman ps -a --format '{{.Names}} {{.Ports}}' 2>/dev/null | grep -F "127.0.0.1:${port}->" || true)"
    if [ -n "$publisher" ]; then
        case "$publisher" in
            "$expected "* | "$expected "*) return 0 ;;
            *) fail "host port 127.0.0.1:${port} is published by an unexpected container: ${publisher}. Rename or remove it manually; refusing to modify it." ;;
        esac
    fi
}

container_exists() {
    podman container exists "$1" >/dev/null 2>&1
}

container_running() {
    [ "$(podman inspect --format '{{.State.Running}}' "$1" 2>/dev/null)" = "true" ]
}

# Validate an existing container's identity (image, port, volume) without
# inspecting its environment. Returns 0 when it matches this project.
validate_pg_container() {
    local image mounts ports
    image="$(podman inspect --format '{{.ImageName}}' "$PG_CONTAINER" 2>/dev/null || true)"
    mounts="$(podman inspect --format '{{range .Mounts}}{{.Name}}:{{.Destination}} {{end}}' "$PG_CONTAINER" 2>/dev/null || true)"
    ports="$(podman inspect --format '{{json .HostConfig.PortBindings}}' "$PG_CONTAINER" 2>/dev/null || true)"
    [ "$image" = "$PG_IMAGE" ] || return 1
    case "$mounts" in
        *"${PG_VOLUME}:/var/lib/postgresql"*) ;;
        *) return 1 ;;
    esac
    case "$ports" in
        *"5432/tcp"*"127.0.0.1"*"$PG_PORT"*) ;;
        *) return 1 ;;
    esac
    return 0
}

validate_redis_container() {
    local image mounts ports
    image="$(podman inspect --format '{{.ImageName}}' "$REDIS_CONTAINER" 2>/dev/null || true)"
    mounts="$(podman inspect --format '{{range .Mounts}}{{.Name}}:{{.Destination}} {{end}}' "$REDIS_CONTAINER" 2>/dev/null || true)"
    ports="$(podman inspect --format '{{json .HostConfig.PortBindings}}' "$REDIS_CONTAINER" 2>/dev/null || true)"
    [ "$image" = "$REDIS_IMAGE" ] || return 1
    case "$mounts" in
        *"${REDIS_VOLUME}:/data"*) ;;
        *) return 1 ;;
    esac
    case "$ports" in
        *"6379/tcp"*"127.0.0.1"*"$REDIS_PORT"*) ;;
        *) return 1 ;;
    esac
    return 0
}

ensure_pg() {
    refuse_port_conflict "$PG_PORT" "$PG_CONTAINER"
    if container_exists "$PG_CONTAINER"; then
        validate_pg_container \
            || fail "container $PG_CONTAINER exists but does not match this project (expected ${PG_IMAGE} on 127.0.0.1:${PG_PORT} with volume ${PG_VOLUME}). Rename or remove it manually; refusing to recreate it."
        if container_running "$PG_CONTAINER"; then
            echo "dev-services: container $PG_CONTAINER already running."
        else
            podman start "$PG_CONTAINER" >/dev/null \
                || fail "could not start container $PG_CONTAINER."
            echo "dev-services: container $PG_CONTAINER started."
        fi
    else
        podman run -d \
            --name "$PG_CONTAINER" \
            -p "127.0.0.1:${PG_PORT}:5432" \
            -v "${PG_VOLUME}:/var/lib/postgresql" \
            -e "POSTGRES_USER=${PG_USER}" \
            -e "POSTGRES_PASSWORD=${PG_USER}" \
            -e "POSTGRES_DB=${PG_DEV_DB}" \
            "$PG_IMAGE" >/dev/null \
            || fail "could not create container $PG_CONTAINER."
        echo "dev-services: container $PG_CONTAINER created."
    fi
}

ensure_redis() {
    refuse_port_conflict "$REDIS_PORT" "$REDIS_CONTAINER"
    if container_exists "$REDIS_CONTAINER"; then
        validate_redis_container \
            || fail "container $REDIS_CONTAINER exists but does not match this project (expected ${REDIS_IMAGE} on 127.0.0.1:${REDIS_PORT} with volume ${REDIS_VOLUME}). Rename or remove it manually; refusing to recreate it."
        if container_running "$REDIS_CONTAINER"; then
            echo "dev-services: container $REDIS_CONTAINER already running."
        else
            podman start "$REDIS_CONTAINER" >/dev/null \
                || fail "could not start container $REDIS_CONTAINER."
            echo "dev-services: container $REDIS_CONTAINER started."
        fi
    else
        podman run -d \
            --name "$REDIS_CONTAINER" \
            -p "127.0.0.1:${REDIS_PORT}:6379" \
            -v "${REDIS_VOLUME}:/data" \
            "$REDIS_IMAGE" >/dev/null \
            || fail "could not create container $REDIS_CONTAINER."
        echo "dev-services: container $REDIS_CONTAINER created."
    fi
}

wait_pg_ready() {
    local i
    for i in $(seq 1 "$MAX_WAIT"); do
        if podman exec "$PG_CONTAINER" pg_isready -U "$PG_USER" -d "$PG_DEV_DB" >/dev/null 2>&1; then
            return 0
        fi
        sleep 1
    done
    fail "postgres did not become ready within ${MAX_WAIT}s."
}

wait_redis_ready() {
    local i
    for i in $(seq 1 "$MAX_WAIT"); do
        if podman exec "$REDIS_CONTAINER" redis-cli ping >/dev/null 2>&1; then
            return 0
        fi
        sleep 1
    done
    fail "redis did not become ready within ${MAX_WAIT}s."
}

db_exists() {
    [ "$(podman exec "$PG_CONTAINER" psql -U "$PG_USER" -d postgres -tAc "SELECT 1 FROM pg_database WHERE datname='$1'" 2>/dev/null)" = "1" ]
}

ensure_volume "$PG_VOLUME"
ensure_volume "$REDIS_VOLUME"
ensure_pg
ensure_redis
wait_pg_ready
wait_redis_ready

db_exists "$PG_DEV_DB" \
    || fail "database $PG_DEV_DB is missing; the postgres volume may belong to another setup. Refusing to modify data."

if db_exists "$PG_TEST_DB"; then
    echo "dev-services: database $PG_TEST_DB already exists."
else
    podman exec "$PG_CONTAINER" createdb -U "$PG_USER" -O "$PG_USER" "$PG_TEST_DB" \
        || fail "could not create database $PG_TEST_DB."
    echo "dev-services: database $PG_TEST_DB created."
fi

echo "dev-services: postgres ready on 127.0.0.1:${PG_PORT}."
echo "dev-services: redis ready on 127.0.0.1:${REDIS_PORT}."
