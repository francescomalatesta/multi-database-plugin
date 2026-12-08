@foreach ($databases as $database)
if ! sudo -u postgres psql -v ON_ERROR_STOP=1 -d '{{ $database }}' <<'VITO_MULTI_DATABASE_UNLINK'
DO $mdb$
@include('multi-database::ssh.postgresql._declare')
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_catalog.pg_roles WHERE rolname = u) THEN
        RAISE EXCEPTION 'role "%" does not exist', u;
    END IF;

@include('multi-database::ssh.postgresql._revoke')
END
$mdb$;
VITO_MULTI_DATABASE_UNLINK
then
    echo 'VITO_SSH_ERROR' && exit 1
fi

@endforeach
echo "User {{ $username }} unlinked from {{ implode(', ', $databases) }}"
