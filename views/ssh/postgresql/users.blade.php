# Login roles and the databases they own or were granted privileges on. PUBLIC's default CONNECT
# privilege is left out on purpose: with it every role would look linked to every database.
if ! sudo -u postgres psql -tA -F '|' -v ON_ERROR_STOP=1 <<'VITO_MULTI_DATABASE_USERS'
SELECT r.rolname,
       coalesce((
           SELECT string_agg(d.datname, ',' ORDER BY d.datname)
           FROM pg_catalog.pg_database d
           WHERE NOT d.datistemplate
             AND (d.datdba = r.oid OR EXISTS (SELECT 1 FROM aclexplode(d.datacl) a WHERE a.grantee = r.oid))
       ), '')
FROM pg_catalog.pg_roles r
WHERE r.rolcanlogin
ORDER BY r.rolname;
VITO_MULTI_DATABASE_USERS
then
    echo 'VITO_SSH_ERROR' && exit 1
fi
