# Hand everything the role owns to postgres and drop its privileges in every database, then drop the role.
if sudo -u postgres psql -tAc "SELECT 1 FROM pg_roles WHERE rolname = '{{ $username }}'" | grep -q 1; then
    MDB_DATABASES="$(sudo -u postgres psql -tA -v ON_ERROR_STOP=1 -c "SELECT datname FROM pg_database WHERE datallowconn AND NOT datistemplate ORDER BY datname")" || { echo 'VITO_SSH_ERROR' && exit 1; }
    while IFS= read -r MDB_DATABASE; do
        [ -z "$MDB_DATABASE" ] && continue
        if ! sudo -u postgres psql -v ON_ERROR_STOP=1 -d "$MDB_DATABASE" <<'VITO_MULTI_DATABASE_DELETE_USER'
REASSIGN OWNED BY "{{ $username }}" TO postgres;
DROP OWNED BY "{{ $username }}";
VITO_MULTI_DATABASE_DELETE_USER
        then
            echo 'VITO_SSH_ERROR' && exit 1
        fi
    done <<< "$MDB_DATABASES"
fi

if ! sudo -u postgres psql -v ON_ERROR_STOP=1 -c "DROP ROLE IF EXISTS \"{{ $username }}\""; then
    echo 'VITO_SSH_ERROR' && exit 1
fi

echo "User {{ $username }} deleted"
