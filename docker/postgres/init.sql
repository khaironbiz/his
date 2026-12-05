-- HIS + RME + ERP — PostgreSQL 16 Initialization (7 Explicit Schemas + Non-Superuser RLS)
CREATE EXTENSION IF NOT EXISTS pgcrypto;
CREATE EXTENSION IF NOT EXISTS pg_trgm;

CREATE SCHEMA IF NOT EXISTS master;
CREATE SCHEMA IF NOT EXISTS clinical;
CREATE SCHEMA IF NOT EXISTS pharmacy;
CREATE SCHEMA IF NOT EXISTS billing;
CREATE SCHEMA IF NOT EXISTS accounting;
CREATE SCHEMA IF NOT EXISTS procurement;
CREATE SCHEMA IF NOT EXISTS audit;

DO $$
BEGIN
    IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'his_app_user') THEN
        CREATE ROLE his_app_user LOGIN PASSWORD 'secret_app_password' NOSUPERUSER NOCREATEDB NOCREATEROLE;
    END IF;
END $$;

GRANT USAGE, CREATE ON SCHEMA public, master, clinical, pharmacy, billing, accounting, procurement, audit TO his_app_user;

ALTER DEFAULT PRIVILEGES IN SCHEMA public, master, clinical, pharmacy, billing, accounting, procurement
    GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO his_app_user;

ALTER DEFAULT PRIVILEGES IN SCHEMA public, master, clinical, pharmacy, billing, accounting, procurement, audit
    GRANT USAGE, SELECT ON SEQUENCES TO his_app_user;

-- Schema audit is strictly append-only (no UPDATE / DELETE)
ALTER DEFAULT PRIVILEGES IN SCHEMA audit
    GRANT SELECT, INSERT ON TABLES TO his_app_user;
