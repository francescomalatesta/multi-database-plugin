DECLARE
    u text := '{{ $username }}';
    db text := current_database();
    db_owner text := (SELECT pg_catalog.pg_get_userbyid(d.datdba) FROM pg_catalog.pg_database d WHERE d.datname = current_database());
    pg15 boolean := current_setting('server_version_num')::int >= 150000;
    creator text;
    -- Roles whose new objects the user should see: postgres, the database owner and the roles linked to the database.
    creators text[] := ARRAY(
        SELECT DISTINCT r.rolname
        FROM pg_catalog.pg_roles r
        WHERE r.rolname <> '{{ $username }}'
          AND (
            r.rolname = 'postgres'
            OR r.oid = (SELECT d.datdba FROM pg_catalog.pg_database d WHERE d.datname = current_database())
            OR r.oid IN (
                SELECT a.grantee
                FROM pg_catalog.pg_database d, LATERAL aclexplode(d.datacl) a
                WHERE d.datname = current_database()
            )
          )
    );
