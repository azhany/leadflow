-- Local development only: reset the public schema for a clean `make reset-db`.
--
-- Run through the postgres service so DB_APP_USER (set by compose.yaml) is
-- available to psql. Recreating the schema revokes the app role's original
-- grants, so re-grant them here or the next `php artisan migrate` fails with
-- "permission denied for schema public".
\getenv app_user DB_APP_USER

DROP SCHEMA IF EXISTS public CASCADE;
CREATE SCHEMA public;
GRANT USAGE, CREATE ON SCHEMA public TO :"app_user";
