#!/usr/bin/env bash
# Dumps the PRS Postgres database to a compressed, verified file (optionally encrypted).
#
#   DATABASE_URL=postgresql://... [BACKUP_PASSPHRASE=...] scripts/backup-db.sh [output-dir]
#
# Uses the official postgres image so the client is always recent enough for the server.
set -euo pipefail

: "${DATABASE_URL:?DATABASE_URL is required}"
OUT_DIR="${1:-backups}"
STAMP="$(date -u +%Y%m%d-%H%M%S)"
NAME="prs-${STAMP}.dump"

mkdir -p "$OUT_DIR"
OUT_ABS="$(cd "$OUT_DIR" && pwd)"

# Use the client tools of the same major version as the server, so the dump restores cleanly
# into that version (newer clients emit settings older servers reject).
if [ -z "${PG_IMAGE:-}" ]; then
    VERSION_NUM="$(docker run --rm --network host -e DATABASE_URL postgres:18 sh -c 'psql "$DATABASE_URL" -tAc "SHOW server_version_num"' | tr -d '[:space:]')"
    PG_IMAGE="postgres:$((VERSION_NUM / 10000))"
fi
echo "Server version ${VERSION_NUM:-unknown} → using ${PG_IMAGE} tools."
echo "Restore this backup with the ${PG_IMAGE} image (or PostgreSQL client $(echo "$PG_IMAGE" | cut -d: -f2)). Created ${STAMP} UTC." > "${OUT_ABS}/RESTORE-WITH.txt"

echo "Dumping database to ${NAME} ..."
docker run --rm --network host -e DATABASE_URL -v "${OUT_ABS}:/out" "$PG_IMAGE" \
    sh -c 'pg_dump --format=custom --compress=9 --no-owner --no-acl --file "/out/'"${NAME}"'" "$DATABASE_URL"'

# Make sure the file is a readable archive before keeping it.
TABLES="$(docker run --rm -v "${OUT_ABS}:/out" "$PG_IMAGE" pg_restore --list "/out/${NAME}" | grep -c ' TABLE DATA ' || true)"
if [ "${TABLES}" -eq 0 ]; then
    echo "Backup verification failed: no table data in archive." >&2
    exit 1
fi
echo "Verified: ${TABLES} tables, $(du -h "${OUT_ABS}/${NAME}" | cut -f1)."

if [ -n "${BACKUP_PASSPHRASE:-}" ]; then
    printf '%s' "$BACKUP_PASSPHRASE" | gpg --batch --yes --quiet --pinentry-mode loopback --passphrase-fd 0 \
        --symmetric --cipher-algo AES256 --output "${OUT_ABS}/${NAME}.gpg" "${OUT_ABS}/${NAME}"
    rm -f "${OUT_ABS}/${NAME}"
    echo "Encrypted: ${NAME}.gpg"
fi
