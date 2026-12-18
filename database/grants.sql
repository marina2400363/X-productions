-- X-Productions: the limited account the website connects with.
--
-- This is a TEMPLATE. database/setup.php replaces {{DB}} and {{PASSWORD}} at run
-- time, so no password is ever stored in Git. Run by setup.php as an
-- administrator, after schema.sql.
--
-- What the account cannot do, on purpose:
--   * delete events, ticket types, bookings, ticket lines or payment proofs
--   * create an administrator or change anyone's role
--   * change prices or lines of an existing booking_items row
--   * create, alter or drop anything

CREATE USER IF NOT EXISTS 'xproductions_app'@'localhost' IDENTIFIED BY '{{PASSWORD}}';
CREATE USER IF NOT EXISTS 'xproductions_app'@'127.0.0.1' IDENTIFIED BY '{{PASSWORD}}';
ALTER USER 'xproductions_app'@'localhost' IDENTIFIED BY '{{PASSWORD}}';
ALTER USER 'xproductions_app'@'127.0.0.1' IDENTIFIED BY '{{PASSWORD}}';

-- users: column-level writes, so "role" can never be set by the website
GRANT SELECT, INSERT (full_name, email, password_hash), UPDATE (full_name, email, password_hash)
  ON `{{DB}}`.users TO 'xproductions_app'@'localhost', 'xproductions_app'@'127.0.0.1';

GRANT SELECT ON `{{DB}}`.categories
  TO 'xproductions_app'@'localhost', 'xproductions_app'@'127.0.0.1';

GRANT SELECT, INSERT, UPDATE ON `{{DB}}`.events
  TO 'xproductions_app'@'localhost', 'xproductions_app'@'127.0.0.1';

-- schedule rows are replaced when an event is edited: the only DELETE allowed
GRANT SELECT, INSERT, UPDATE, DELETE ON `{{DB}}`.event_program_items
  TO 'xproductions_app'@'localhost', 'xproductions_app'@'127.0.0.1';

GRANT SELECT, INSERT, UPDATE ON `{{DB}}`.ticket_types
  TO 'xproductions_app'@'localhost', 'xproductions_app'@'127.0.0.1';

GRANT SELECT, INSERT, UPDATE ON `{{DB}}`.bookings
  TO 'xproductions_app'@'localhost', 'xproductions_app'@'127.0.0.1';

GRANT SELECT, INSERT ON `{{DB}}`.booking_items
  TO 'xproductions_app'@'localhost', 'xproductions_app'@'127.0.0.1';

GRANT SELECT, INSERT ON `{{DB}}`.payment_proofs
  TO 'xproductions_app'@'localhost', 'xproductions_app'@'127.0.0.1';
