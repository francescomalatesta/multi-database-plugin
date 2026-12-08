@php
    $tablePrivileges = match ($permission) {
        'read' => 'SELECT',
        'write' => 'SELECT, INSERT, UPDATE, DELETE, REFERENCES, TRIGGER',
        default => 'ALL PRIVILEGES',
    };
    $sequencePrivileges = match ($permission) {
        'read' => 'SELECT',
        'write' => 'USAGE, SELECT, UPDATE',
        default => 'ALL PRIVILEGES',
    };
    $functionPrivileges = match ($permission) {
        'read' => null,
        'write' => 'EXECUTE',
        default => 'ALL PRIVILEGES',
    };
    $databasePrivileges = $permission === 'admin' ? 'ALL PRIVILEGES' : 'CONNECT';
@endphp
if ! sudo -u postgres psql -v ON_ERROR_STOP=1 -d '{{ $database }}' <<'VITO_MULTI_DATABASE_LINK'
DO $mdb$
@include('multi-database::ssh.postgresql._declare')
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_catalog.pg_roles WHERE rolname = u) THEN
        RAISE EXCEPTION 'role "%" does not exist', u;
    END IF;

@include('multi-database::ssh.postgresql._revoke')

    -- Grant the "{{ $permission }}" permission.
    EXECUTE format('GRANT {{ $databasePrivileges }} ON DATABASE %I TO %I', db, u);
    IF EXISTS (SELECT 1 FROM pg_namespace WHERE nspname = 'public') THEN
@if ($permission === 'read')
        EXECUTE format('GRANT USAGE ON SCHEMA public TO %I', u);
@else
        IF pg15 THEN
            EXECUTE format('GRANT USAGE, CREATE ON SCHEMA public TO %I', u);
        ELSE
            EXECUTE format('GRANT USAGE ON SCHEMA public TO %I', u);
        END IF;
@endif
        EXECUTE format('GRANT {{ $tablePrivileges }} ON ALL TABLES IN SCHEMA public TO %I', u);
        EXECUTE format('GRANT {{ $sequencePrivileges }} ON ALL SEQUENCES IN SCHEMA public TO %I', u);
@if ($functionPrivileges)
        EXECUTE format('GRANT {{ $functionPrivileges }} ON ALL FUNCTIONS IN SCHEMA public TO %I', u);
@endif
        FOREACH creator IN ARRAY creators LOOP
            EXECUTE format('ALTER DEFAULT PRIVILEGES FOR ROLE %I IN SCHEMA public GRANT {{ $tablePrivileges }} ON TABLES TO %I', creator, u);
            EXECUTE format('ALTER DEFAULT PRIVILEGES FOR ROLE %I IN SCHEMA public GRANT {{ $sequencePrivileges }} ON SEQUENCES TO %I', creator, u);
@if ($functionPrivileges)
            EXECUTE format('ALTER DEFAULT PRIVILEGES FOR ROLE %I IN SCHEMA public GRANT {{ $functionPrivileges }} ON FUNCTIONS TO %I', creator, u);
@endif
        END LOOP;
    END IF;
END
$mdb$;
VITO_MULTI_DATABASE_LINK
then
    echo 'VITO_SSH_ERROR' && exit 1
fi

echo "User {{ $username }} linked to {{ $database }} ({{ $permission }})"
