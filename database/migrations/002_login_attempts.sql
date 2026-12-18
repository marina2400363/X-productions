-- Failed sign-in attempts, used to limit password guessing.
-- Safe to run again: it creates nothing that already exists and removes nothing.
CREATE TABLE IF NOT EXISTS login_attempts (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  email         VARCHAR(254) NOT NULL,
  ip_address    VARCHAR(45)  NOT NULL,
  attempted_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,   -- UTC
  PRIMARY KEY (id),
  KEY ix_login_attempts_who (email, ip_address, attempted_at),
  KEY ix_login_attempts_ip (ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The website may delete rows here (and only the program rows elsewhere).
GRANT SELECT, INSERT, DELETE ON `{{DB}}`.login_attempts TO 'xproductions_app'@'localhost';
GRANT SELECT, INSERT, DELETE ON `{{DB}}`.login_attempts TO 'xproductions_app'@'127.0.0.1';
