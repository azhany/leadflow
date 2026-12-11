#!/bin/sh
# Runs once on first postgres container start (empty data volume).
# Creates the application role used by Laravel and grants it on the dev database.
# Reads the password from a mounted docker secret; never prints it.
set -eu

APP_PASSWORD="$(cat /run/secrets/db_app_password)"
DB_NAME="${POSTGRES_DB:-lead_agent}"
APP_USER="${DB_APP_USER:-lead_agent_app}"

psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$DB_NAME" <<SQL
DO \$\$
BEGIN
  IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = '${APP_USER}') THEN
    CREATE ROLE ${APP_USER} LOGIN PASSWORD '${APP_PASSWORD}';
  END IF;
END
\$\$;
GRANT CONNECT ON DATABASE ${DB_NAME} TO ${APP_USER};
GRANT USAGE, CREATE ON SCHEMA public TO ${APP_USER};
SQL
