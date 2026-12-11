-- The app user creates one database per company, so it needs CREATEDB.
-- The superuser created by the image already has it; this also adds the
-- database the test suite uses.
SELECT 'CREATE DATABASE devinar_testing'
WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = 'devinar_testing')\gexec
