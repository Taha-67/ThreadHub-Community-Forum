-- ThreadHub | Dedicated least-privilege application database user template
-- Replace REPLACE_WITH_STRONG_LOCAL_PASSWORD before running as MariaDB/MySQL root.
-- Never commit real credentials or execute this with production root in config/local.php.

CREATE USER IF NOT EXISTS 'threadhub_app'@'127.0.0.1'
    IDENTIFIED BY 'REPLACE_WITH_STRONG_LOCAL_PASSWORD';

CREATE USER IF NOT EXISTS 'threadhub_app'@'localhost'
    IDENTIFIED BY 'REPLACE_WITH_STRONG_LOCAL_PASSWORD';

GRANT SELECT, INSERT, UPDATE, DELETE
    ON `threadhub_v2`.*
    TO 'threadhub_app'@'127.0.0.1';

GRANT SELECT, INSERT, UPDATE, DELETE
    ON `threadhub_v2`.*
    TO 'threadhub_app'@'localhost';

-- For a local test installation, grant these same privileges on threadhub_v2_test separately.
