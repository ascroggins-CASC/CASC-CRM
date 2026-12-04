#!/bin/sh
set -eu

# Run once on a fresh local MariaDB instance as its socket administrator.
root=$(CDPATH='' cd -- "$(dirname -- "$0")/.." && pwd)
export LC_ALL=C

if ! id cocampus >/dev/null 2>&1; then
    echo 'Create the Linux cocampus service account before initializing MariaDB.' >&2
    exit 1
fi

database=cocampus
set -- "$root"/migrations/[0-9][0-9][0-9]_*.sql
if [ ! -f "$1" ]; then
    echo 'No numbered CRM migrations were found. Setup stopped.' >&2
    exit 1
fi

maria() {
    mariadb --protocol=socket --batch --skip-reconnect --skip-force "$@"
}

account_count=$(maria --skip-column-names -e "SELECT COUNT(*) FROM mysql.user WHERE User = 'cocampus' AND Host = 'localhost'")
if [ "$account_count" != 0 ]; then
    echo 'The cocampus MariaDB account already exists. Setup stopped.' >&2
    exit 1
fi

# CREATE DATABASE fails if this is not an empty installation.
maria -e 'CREATE DATABASE cocampus CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'

for migration in "$@"; do
    echo "Applying ${migration##*/}"
    if ! maria "$database" < "$migration"; then
        echo "Migration ${migration##*/} failed. Inspect the schema before retrying. Existing tables were kept." >&2
        exit 1
    fi
done

maria <<'SQL'
CREATE USER 'cocampus'@'localhost' IDENTIFIED VIA unix_socket;
GRANT SELECT, INSERT, UPDATE, DELETE ON cocampus.* TO 'cocampus'@'localhost';
SQL

echo 'MariaDB schema and local cocampus database account are ready.'
