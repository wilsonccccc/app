#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/../.."
# A unique project keeps application volumes out of this backup/restore test.
project="zilfu-backup-smoke-$$"
compose=(docker compose -p "$project" -f docker/postgres/backup-smoke.yml)

cleanup() {
    status=$?
    if (( status != 0 )); then
        "${compose[@]}" --profile restore logs --tail 100 || true
    fi
    "${compose[@]}" --profile restore down --volumes --remove-orphans --rmi local
}
trap cleanup EXIT

"${compose[@]}" build postgres restored
"${compose[@]}" up -d --wait --wait-timeout 120 postgres
"${compose[@]}" exec -T --user postgres postgres pgbackrest --stanza=zilfu stanza-create
"${compose[@]}" exec -T --user postgres postgres pgbackrest --stanza=zilfu check
"${compose[@]}" exec -T --user postgres postgres psql -v ON_ERROR_STOP=1 -U backup_test_user -d zilfu_backup_test -c \
    "CREATE TABLE backup_probe (id integer PRIMARY KEY); INSERT INTO backup_probe VALUES (1);"
"${compose[@]}" exec -T --user postgres postgres pgbackrest --stanza=zilfu --type=full backup
"${compose[@]}" exec -T --user postgres postgres psql -v ON_ERROR_STOP=1 -U backup_test_user -d zilfu_backup_test -c \
    "INSERT INTO backup_probe VALUES (2);"
"${compose[@]}" exec -T --user postgres postgres pgbackrest --stanza=zilfu --type=incr backup

# This row must be recovered exclusively from WAL archived after the last backup.
"${compose[@]}" exec -T --user postgres postgres psql -v ON_ERROR_STOP=1 -U backup_test_user -d zilfu_backup_test -c \
    "INSERT INTO backup_probe VALUES (3);"
"${compose[@]}" exec -T --user postgres postgres pgbackrest --stanza=zilfu check
"${compose[@]}" stop postgres

# Restore into a separate empty volume, leaving the original database intact.
# PGDATA must expand inside the container.
# shellcheck disable=SC2016
"${compose[@]}" run --rm --no-deps restored sh -ec \
    'install -d -o postgres -g postgres -m 0700 "$PGDATA"; exec gosu postgres pgbackrest --stanza=zilfu --type=default restore'
"${compose[@]}" up -d --wait --wait-timeout 120 restored
actual=$("${compose[@]}" exec -T --user postgres restored psql -v ON_ERROR_STOP=1 -U backup_test_user -d zilfu_backup_test -Atc \
    "SELECT string_agg(id::text, ',' ORDER BY id) FROM backup_probe;")
if [[ "$actual" != "1,2,3" ]]; then
    echo "Backup restore failed: expected 1,2,3; got $actual" >&2
    exit 1
fi
echo "Verified full backup, incremental backup, and archived WAL recovery."
