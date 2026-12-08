# multi-database probe: prints key=value lines and never fails when an engine is missing.
# Vito runs every command with "set -e", so each check that may fail ends in "|| true".

# PostgreSQL
if command -v psql >/dev/null 2>&1; then
    echo "postgresql.client=$(psql --version 2>/dev/null | head -n 1 || true)"
fi
echo "postgresql.server=$(ls -d /usr/lib/postgresql/*/bin/postgres 2>/dev/null | sort -V | tail -n 1 || true)"
if command -v pg_lsclusters >/dev/null 2>&1; then
    pg_lsclusters -h 2>/dev/null | awk '{print "postgresql.cluster="$1":"$2":"$3":"$4}' || true
fi
echo "postgresql.active=$(systemctl is-active postgresql 2>/dev/null || true)"

# MySQL / MariaDB (they cannot be installed side by side)
MDB_SERVER=""
for bin in /usr/sbin/mariadbd /usr/sbin/mysqld; do
    if [ -z "$MDB_SERVER" ] && [ -x "$bin" ]; then
        MDB_SERVER="$("$bin" --version 2>/dev/null | head -n 1 || true)"
    fi
done
echo "mysql.server=$MDB_SERVER"
if command -v mariadb >/dev/null 2>&1; then
    echo "mysql.client=$(mariadb -V 2>/dev/null | head -n 1 || true)"
elif command -v mysql >/dev/null 2>&1; then
    echo "mysql.client=$(mysql -V 2>/dev/null | head -n 1 || true)"
fi
echo "mysql.active=$(systemctl is-active mysql 2>/dev/null || true)"
echo "mariadb.active=$(systemctl is-active mariadb 2>/dev/null || true)"

echo "probe.done=1"
