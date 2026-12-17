# X-Productions

## Local demo

Use PHP 8.4 with mbstring and pdo_sqlite enabled. From the repository root run

```sh
php -S 127.0.0.1:8080 router.php
```

On Windows you can also run `start.cmd` with PHP on PATH or in `var/php/`.

Open http://127.0.0.1:8080/ and create an account. Use the router for every request. Serving this directory as a static website would expose private files and bypass the admin gate.

The first API request creates SQLite and session files in the ignored `var/` directory. Set `XP_DATA_DIR` to override it. Registration always creates customers. To try the three sample bookings, register `demo@xproductions.test` with a password of your choice.

For a local admin, register a separate account, sign out and use a SQLite editor on `var/xp.sqlite` to run the following with your registered address.

```sql
UPDATE users SET role = 'admin' WHERE email = 'your-address@example.test';
```

Sign in again to open the dashboard. Events, bookings, payment review and ticket checks are simulations stored in the browser. Use the same browser profile for both accounts and fictional data only. No payments are processed.

## Test

With Python 3 and PHP on PATH, run `python tests/auth.py`. The test starts a separate local server with a temporary database.
