@if ($major >= 13)
if ! sudo -u postgres psql -v ON_ERROR_STOP=1 -c "DROP DATABASE IF EXISTS \"{{ $name }}\" WITH (FORCE)"; then
    echo 'VITO_SSH_ERROR' && exit 1
fi
@else
# PostgreSQL < 13 has no WITH (FORCE): stop new connections, end the open ones, then drop.
if ! sudo -u postgres psql -v ON_ERROR_STOP=1 <<'VITO_MULTI_DATABASE_DROP'
REVOKE CONNECT ON DATABASE "{{ $name }}" FROM PUBLIC;
SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = '{{ $name }}' AND pid <> pg_backend_pid();
VITO_MULTI_DATABASE_DROP
then
    echo 'VITO_SSH_ERROR' && exit 1
fi
if ! sudo -u postgres psql -v ON_ERROR_STOP=1 -c "DROP DATABASE IF EXISTS \"{{ $name }}\""; then
    sudo -u postgres psql -c "GRANT CONNECT ON DATABASE \"{{ $name }}\" TO PUBLIC" || true
    echo 'VITO_SSH_ERROR' && exit 1
fi
@endif

echo "Database {{ $name }} deleted"
