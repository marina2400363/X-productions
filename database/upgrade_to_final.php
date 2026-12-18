<?php
// One-time upgrade of a database built before the final schema. Back it up first:
// MariaDB cannot undo table changes, so the backup is the only way back.
//   php database/upgrade_to_final.php --database=xproductions_test --check   (reads only)
//   php database/upgrade_to_final.php --database=xproductions_test
// It stops before changing anything when a record cannot be carried over safely,
// and afterwards compares every value it kept with what was there before.
declare(strict_types=1);

require __DIR__ . '/lib.php';

/** What must be identical before and after: table => [columns, order]. */
const XP_KEPT = [
    'users'               => ['id, full_name, email, password_hash, role, created_at', 'id'],
    'categories'          => ['id, slug, name, label, sort_order', 'id'],
    'events'              => ['id, slug, category_id, category_label, name, artist, city, venue, venue_note, doors_info,
                               event_date, start_time, description, image, status, featured_position, deleted_at, created_at', 'id'],
    'event_program_items' => ['event_id, position, time_label, title', 'event_id, position'],
    'ticket_types'        => ['id, event_id, code, name, note, price_egp, quantity_total, quantity_available, position, deleted_at', 'id'],
    'bookings'            => ['id, code, user_id, event_id, stock_reserved, total_egp, idempotency_key, held_until, submitted_at,
                               reviewed_by, reviewed_at, rejection_reason, refund_status, refunded_by, refunded_at,
                               ticket_token, checked_in_at, checked_in_by, created_at', 'id'],
    'booking_items'       => ['booking_id, ticket_type_id, ticket_type_name, unit_price_egp, quantity', 'booking_id, ticket_type_id'],
    'payment_proofs'      => ['booking_id, stored_name, original_name, mime_type, size_bytes, sha256', 'booking_id'],
    'login_attempts'      => ['id, email, ip_address, attempted_at', 'id'],
];

/** A hold the customer swapped for another was stored as 'expired' with its deadline erased. */
const XP_REPLACED = "status = 'expired' AND held_until IS NULL";

function xp_rows(PDO $pdo, string $sql): array
{
    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

function xp_snapshot(PDO $pdo): array
{
    $rows = [];
    foreach (XP_KEPT as $table => [$columns, $order]) {
        $rows[$table] = xp_rows($pdo, "SELECT {$columns} FROM {$table} ORDER BY {$order}");
    }
    return $rows;
}

function xp_column_count(PDO $pdo): int
{
    return (int) $pdo->query('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE()')->fetchColumn();
}

/** Every reason this database cannot be upgraded without guessing. */
function xp_problems(PDO $pdo): array
{
    $checks = [
        'the copy of the event kept on a booking differs from the event' =>
            'SELECT b.code FROM bookings b JOIN events e ON e.id = b.event_id
              WHERE NOT (b.event_name <=> e.name AND b.venue <=> e.venue
                     AND b.event_date <=> e.event_date AND b.start_time <=> e.start_time)',
        'two active holds for one customer and event' =>
            "SELECT GROUP_CONCAT(code) AS code FROM bookings WHERE status = 'held' GROUP BY user_id, event_id HAVING COUNT(*) > 1",
        'pending without reserved tickets, but not a late screenshot' =>
            "SELECT code FROM bookings WHERE status = 'pending' AND stock_reserved = 0
                AND NOT (held_until IS NOT NULL AND submitted_at >= held_until)",
        'held or approved without reserved tickets' =>
            "SELECT code FROM bookings WHERE status IN ('held','approved') AND stock_reserved = 0",
        'rejected or expired with reserved tickets' =>
            "SELECT code FROM bookings WHERE status IN ('rejected','expired') AND stock_reserved = 1",
        'a replaced hold that has a payment attached' =>
            'SELECT b.code FROM bookings b LEFT JOIN payment_proofs p ON p.booking_id = b.id
              WHERE b.' . str_replace('AND ', 'AND b.', XP_REPLACED) . ' AND (p.booking_id IS NOT NULL OR b.submitted_at IS NOT NULL)',
        'a position too large for TINYINT' =>
            'SELECT event_id AS code FROM ticket_types WHERE position > 255
              UNION SELECT event_id FROM event_program_items WHERE position > 255',
        'a sign-in attempt number too large for INT' =>
            'SELECT id AS code FROM login_attempts WHERE id > 4294967295',
    ];
    $problems = [];
    foreach ($checks as $reason => $sql) {
        $found = array_column(xp_rows($pdo, $sql), 'code');
        if ($found !== []) {
            $problems[] = $reason . ': ' . implode(', ', array_slice($found, 0, 20)) . (count($found) > 20 ? ' ...' : '');
        }
    }
    return $problems;
}

/** In order: what replaces a rule is in place before the old one is removed. */
function xp_statements(): array
{
    return [
        "ALTER TABLE bookings
            ADD INDEX ix_bookings_hold (user_id, event_id, status),
            MODIFY status ENUM('held','pending','approved','rejected','expired','replaced') NOT NULL",
        'ALTER TABLE bookings DROP CONSTRAINT chk_bookings_held, DROP CONSTRAINT chk_bookings_must_release',
        "UPDATE bookings SET status = 'replaced' WHERE " . XP_REPLACED,
        "ALTER TABLE bookings
            ADD CONSTRAINT chk_bookings_must_release CHECK (status NOT IN ('rejected','expired','replaced') OR stock_reserved = 0),
            ADD CONSTRAINT chk_bookings_pending_late CHECK (status <> 'pending' OR stock_reserved = 1
                OR (held_until IS NOT NULL AND submitted_at >= held_until)),
            ADD CONSTRAINT chk_bookings_held CHECK (status NOT IN ('held','expired') OR held_until IS NOT NULL)",
        'ALTER TABLE bookings DROP INDEX uq_bookings_one_hold',
        'ALTER TABLE bookings DROP COLUMN hold_user_id, DROP COLUMN event_name, DROP COLUMN event_date,
            DROP COLUMN start_time, DROP COLUMN venue, DROP COLUMN updated_at',
        'ALTER TABLE users DROP COLUMN updated_at',
        'ALTER TABLE events DROP COLUMN updated_at',
        'ALTER TABLE ticket_types DROP COLUMN created_at, DROP COLUMN updated_at, MODIFY position TINYINT UNSIGNED NOT NULL',
        'ALTER TABLE events DROP FOREIGN KEY fk_events_category',
        'ALTER TABLE categories MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT',
        'ALTER TABLE events MODIFY category_id INT UNSIGNED NOT NULL',
        'ALTER TABLE events ADD CONSTRAINT fk_events_category FOREIGN KEY (category_id) REFERENCES categories (id)',
        'ALTER TABLE event_program_items DROP COLUMN id, ADD PRIMARY KEY (event_id, position),
            DROP INDEX uq_program_position, MODIFY position TINYINT UNSIGNED NOT NULL',
        'ALTER TABLE booking_items DROP COLUMN id, ADD PRIMARY KEY (booking_id, ticket_type_id),
            DROP INDEX uq_booking_items_type',
        'ALTER TABLE payment_proofs DROP COLUMN id, ADD PRIMARY KEY (booking_id),
            DROP INDEX uq_proofs_booking, DROP COLUMN uploaded_at',
        'ALTER TABLE login_attempts MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT',
    ];
}

$options = xp_options($argv);
$database = xp_database_name($options);

try {
    $pdo = xp_admin($database);
    $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');

    $old = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'bookings' AND column_name = 'hold_user_id'")->fetchColumn();
    if ($old === 0) {
        throw new RuntimeException('Nothing to do: this database already has the final schema, or a half-finished upgrade. '
            . 'For the second, restore the backup.');
    }

    $problems = xp_problems($pdo);
    if ($problems !== []) {
        throw new RuntimeException("Nothing was changed. These records need a decision first:\n  " . implode("\n  ", $problems));
    }

    $columnsBefore = xp_column_count($pdo);
    $replaced = array_column(xp_rows($pdo, 'SELECT code FROM bookings WHERE ' . XP_REPLACED . ' ORDER BY id'), 'code');
    $noDeadline = array_column(xp_rows($pdo, "SELECT CONCAT(code, ' (', status, ')') AS code FROM bookings
        WHERE held_until IS NULL AND NOT (status = 'expired') ORDER BY id"), 'code');
    echo "columns now: {$columnsBefore}\n";
    echo 'replaced holds to convert: ' . count($replaced) . ($replaced ? ' - ' . implode(', ', $replaced) : '') . "\n";
    echo 'bookings with no recorded deadline, left empty: ' . count($noDeadline)
        . ($noDeadline ? ' - ' . implode(', ', $noDeadline) : '') . "\n";
    if (isset($options['check'])) {
        echo "Checks passed. Nothing was changed.\n";
        exit(0);
    }

    $before = xp_snapshot($pdo);
    $statusBefore = array_column(xp_rows($pdo, 'SELECT code, ' . "IF(" . XP_REPLACED . ", 'replaced', status) AS status FROM bookings"), 'status', 'code');
    $shownBefore = xp_rows($pdo, 'SELECT code, event_name, venue, event_date, start_time FROM bookings ORDER BY id');

    foreach (xp_statements() as $i => $statement) {
        try {
            $pdo->exec($statement);
        } catch (PDOException $e) {
            throw new RuntimeException('Step ' . ($i + 1) . ' failed, restore the backup. ' . $e->getMessage(), 0, $e);
        }
    }

    $after = xp_snapshot($pdo);
    $different = [];
    foreach (XP_KEPT as $table => $unused) {
        $same = $before[$table] === $after[$table];
        echo str_pad($table, 22) . str_pad(count($after[$table]) . ' rows', 12) . ($same ? 'identical' : 'DIFFERENT') . "\n";
        if (!$same) {
            $different[] = $table;
        }
    }
    if ($statusBefore !== array_column(xp_rows($pdo, 'SELECT code, status FROM bookings'), 'status', 'code')) {
        $different[] = 'booking statuses';
    }
    $shownAfter = xp_rows($pdo, 'SELECT b.code, e.name AS event_name, e.venue, e.event_date, e.start_time
        FROM bookings b JOIN events e ON e.id = b.event_id ORDER BY b.id');
    if ($shownBefore !== $shownAfter) {
        $different[] = 'event details shown on bookings';
    }
    if ($different !== []) {
        throw new RuntimeException('Restore the backup. Not as before: ' . implode(', ', $different));
    }
    echo 'booking statuses and event details: identical for ' . count($shownAfter) . " bookings\n";
    echo 'columns now: ' . xp_column_count($pdo) . "\nDone: {$database}\n";
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
