    -- Remove what the role was granted on this database, so a lower permission really replaces a higher one.
    IF u <> db_owner THEN
        IF EXISTS (SELECT 1 FROM pg_namespace WHERE nspname = 'public') THEN
            EXECUTE format('REVOKE ALL PRIVILEGES ON ALL TABLES IN SCHEMA public FROM %I CASCADE', u);
            EXECUTE format('REVOKE ALL PRIVILEGES ON ALL SEQUENCES IN SCHEMA public FROM %I CASCADE', u);
            EXECUTE format('REVOKE ALL PRIVILEGES ON ALL FUNCTIONS IN SCHEMA public FROM %I CASCADE', u);
            EXECUTE format('REVOKE ALL ON SCHEMA public FROM %I CASCADE', u);
        END IF;
        EXECUTE format('REVOKE ALL PRIVILEGES ON DATABASE %I FROM %I CASCADE', db, u);
    END IF;
    IF EXISTS (SELECT 1 FROM pg_namespace WHERE nspname = 'public') THEN
        FOREACH creator IN ARRAY creators LOOP
            EXECUTE format('ALTER DEFAULT PRIVILEGES FOR ROLE %I IN SCHEMA public REVOKE ALL ON TABLES FROM %I', creator, u);
            EXECUTE format('ALTER DEFAULT PRIVILEGES FOR ROLE %I IN SCHEMA public REVOKE ALL ON SEQUENCES FROM %I', creator, u);
            EXECUTE format('ALTER DEFAULT PRIVILEGES FOR ROLE %I IN SCHEMA public REVOKE ALL ON FUNCTIONS FROM %I', creator, u);
        END LOOP;
    END IF;
