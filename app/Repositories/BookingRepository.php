<?php
declare(strict_types=1);

namespace XP\Repositories;

use PDO;
use PDOException;

final class BookingRepository implements BookingRepositoryInterface
{
    use Queries;
    use Transactions;

    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';      // no 0/O or 1/I

    public function __construct(private PDO $pdo)
    {
    }

    public function lockUser(int $userId): void
    {
        $this->run('SELECT id FROM users WHERE id = ? FOR UPDATE', [$userId]);
    }

    public function findByKey(int $userId, string $key): ?int
    {
        return $this->id('SELECT id FROM bookings WHERE user_id = ? AND idempotency_key = ?', [$userId, $key]);
    }

    public function lockEvent(int $eventId): ?array
    {
        return $this->run('SELECT * FROM events WHERE id = ? LOCK IN SHARE MODE', [$eventId])->fetch() ?: null;
    }

    public function findHold(int $userId, int $eventId): ?int
    {
        return $this->id("SELECT id FROM bookings WHERE user_id = ? AND event_id = ? AND status = 'held' FOR UPDATE", [$userId, $eventId]);
    }

    public function quantities(int $bookingId): array
    {
        return $this->run(
            'SELECT ticket_type_id, quantity FROM booking_items WHERE booking_id = ? ORDER BY ticket_type_id',
            [$bookingId]
        )->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function lockTicketTypes(int $eventId): array
    {
        // lock by primary key in id order, the same order every stock change uses
        $ids = $this->run('SELECT id FROM ticket_types WHERE event_id = ? ORDER BY id', [$eventId])->fetchAll(PDO::FETCH_COLUMN);
        if ($ids === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $rows = $this->run("SELECT * FROM ticket_types WHERE id IN ({$marks}) ORDER BY id FOR UPDATE", $ids)->fetchAll();
        return array_column($rows, null, 'id');
    }

    public function lockBooking(int $bookingId): void
    {
        $this->run('SELECT id FROM bookings WHERE id = ? FOR UPDATE', [$bookingId]);
    }

    public function overdueHolds(): array
    {
        return $this->run(
            "SELECT id FROM bookings WHERE status = 'held' AND held_until <= UTC_TIMESTAMP() ORDER BY held_until, id"
        )->fetchAll(PDO::FETCH_COLUMN);
    }

    public function findIdByCode(int $userId, string $code): ?int
    {
        return $this->id('SELECT id FROM bookings WHERE user_id = ? AND code = ?', [$userId, $code]);
    }

    public function idsFor(int $userId): array
    {
        // a hold that the customer replaced with another is not listed
        return $this->run(
            "SELECT id FROM bookings WHERE user_id = ? AND status <> 'replaced'
              ORDER BY created_at DESC, id DESC",
            [$userId]
        )->fetchAll(PDO::FETCH_COLUMN);
    }

    public function insertProof(int $bookingId, array $file): void
    {
        $this->run(
            'INSERT INTO payment_proofs (booking_id, stored_name, original_name, mime_type, size_bytes, sha256) VALUES (?, ?, ?, ?, ?, ?)',
            [$bookingId, $file['stored_name'], $file['original_name'], $file['mime_type'], $file['size_bytes'], $file['sha256']]
        );
    }

    public function markPending(int $bookingId, bool $stockReserved): void
    {
        $this->run(
            "UPDATE bookings SET status = 'pending', stock_reserved = ?, submitted_at = UTC_TIMESTAMP() WHERE id = ?",
            [(int) $stockReserved, $bookingId]
        );
    }

    public function takeStock(int $ticketTypeId, int $quantity): bool
    {
        return $this->run(
            'UPDATE ticket_types SET quantity_available = quantity_available - ?
              WHERE id = ? AND deleted_at IS NULL AND quantity_available >= ?',
            [$quantity, $ticketTypeId, $quantity]
        )->rowCount() === 1;
    }

    public function returnStock(int $ticketTypeId, int $quantity): void
    {
        $this->run('UPDATE ticket_types SET quantity_available = quantity_available + ? WHERE id = ?', [$quantity, $ticketTypeId]);
    }

    public function expire(int $bookingId): void
    {
        // a deadline still ahead means the customer replaced it: no screenshot can be added to it later
        $this->run(
            "UPDATE bookings SET stock_reserved = 0,
                    status = IF(held_until > UTC_TIMESTAMP(), 'replaced', 'expired')
              WHERE id = ? AND status = 'held'",
            [$bookingId]
        );
    }

    public function insertHold(array $booking, array $lines, int $seconds, ?string $deadline = null): int
    {
        $event = $booking['event'];
        for ($attempt = 1; ; $attempt++) {
            try {
                $this->run(
                    "INSERT INTO bookings (code, user_id, event_id,
                        status, stock_reserved, total_egp, idempotency_key, held_until)
                     VALUES (?, ?, ?, 'held', 1, ?, ?, COALESCE(?, UTC_TIMESTAMP() + INTERVAL ? SECOND))",
                    [$this->newCode(), $booking['user_id'], $event['id'], $booking['total_egp'], $booking['idempotency_key'], $deadline, $seconds]
                );
                break;
            } catch (PDOException $e) {
                // the random code is already taken: draw another
                if ($attempt >= 3 || !str_contains($e->getMessage(), 'uq_bookings_code')) {
                    throw $e;
                }
            }
        }
        $bookingId = (int) $this->pdo->lastInsertId();
        foreach ($lines as ['type' => $type, 'quantity' => $quantity]) {
            $this->run(
                'INSERT INTO booking_items (booking_id, ticket_type_id, ticket_type_name, unit_price_egp, quantity) VALUES (?, ?, ?, ?, ?)',
                [$bookingId, $type['id'], $type['name'], $type['price_egp'], $quantity]
            );
        }
        return $bookingId;
    }

    public function find(int $bookingId): array
    {
        $booking = $this->run(
            'SELECT b.*, e.slug, e.deleted_at AS event_deleted,
                    e.name AS event_name, e.venue, e.event_date, e.start_time,
                    u.full_name AS customer_name, u.email AS customer_email,
                    p.sha256 AS proof_sha256,
                    b.held_until > UTC_TIMESTAMP() AS live,
                    GREATEST(0, TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), b.held_until)) AS seconds_left
               FROM bookings b JOIN events e ON e.id = b.event_id JOIN users u ON u.id = b.user_id
               LEFT JOIN payment_proofs p ON p.booking_id = b.id
              WHERE b.id = ?',
            [$bookingId]
        )->fetch();
        $booking['items'] = $this->run(
            'SELECT t.code, i.ticket_type_name, i.unit_price_egp, i.quantity
               FROM booking_items i JOIN ticket_types t ON t.id = i.ticket_type_id
              WHERE i.booking_id = ? ORDER BY t.position, t.id',
            [$bookingId]
        )->fetchAll();
        return $booking;
    }

    private function newCode(): string
    {
        $part = '';
        for ($i = 0; $i < 4; $i++) {
            $part .= self::CODE_ALPHABET[random_int(0, 31)];
        }
        return sprintf('XP-%s-%04d', $part, random_int(0, 9999));
    }

    private function id(string $sql, array $values): ?int
    {
        $id = $this->run($sql, $values)->fetchColumn();
        return $id === false ? null : (int) $id;
    }
}
