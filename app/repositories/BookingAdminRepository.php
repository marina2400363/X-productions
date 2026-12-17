<?php
declare(strict_types=1);

namespace XP\Repositories;

use PDO;

final class BookingAdminRepository implements BookingAdminRepositoryInterface
{
    use Queries;

    public function __construct(private PDO $pdo)
    {
    }

    public function search(array $filters): array
    {
        // without a status: what was submitted, not unfinished or abandoned checkouts
        $where = [isset($filters['status']) ? 'b.status = ?' : "b.status IN ('pending', 'approved', 'rejected')"];
        $values = isset($filters['status']) ? [$filters['status']] : [];
        if (isset($filters['eventId'])) {
            $where[] = 'e.slug = ?';
            $values[] = $filters['eventId'];
        }
        if (isset($filters['q'])) {
            $where[] = '(b.code LIKE ? OR u.full_name LIKE ? OR u.email LIKE ? OR e.name LIKE ?)';
            $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
            array_push($values, $like, $like, $like, $like);
        }
        $sql = 'SELECT b.id FROM bookings b JOIN events e ON e.id = b.event_id JOIN users u ON u.id = b.user_id
                 WHERE ' . implode(' AND ', $where) . ' ORDER BY b.created_at DESC, b.id DESC';
        return $this->run($sql, $values)->fetchAll(PDO::FETCH_COLUMN);
    }

    public function findIdByCodeOrTicket(string $ticket): ?int
    {
        $column = preg_match('/^[0-9a-f]{32}$/D', $ticket) ? 'ticket_token' : 'code';
        $id = $this->run("SELECT id FROM bookings WHERE {$column} = ?", [$ticket])->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    public function proofOf(int $bookingId): ?array
    {
        return $this->run('SELECT stored_name, mime_type FROM payment_proofs WHERE booking_id = ?', [$bookingId])->fetch() ?: null;
    }

    public function sameScreenshot(int $bookingId): array
    {
        return $this->run(
            'SELECT b.code FROM payment_proofs mine
               JOIN payment_proofs other ON other.sha256 = mine.sha256 AND other.booking_id <> mine.booking_id
               JOIN bookings b ON b.id = other.booking_id
              WHERE mine.booking_id = ? ORDER BY b.id',
            [$bookingId]
        )->fetchAll(PDO::FETCH_COLUMN);
    }

    public function approve(int $bookingId, int $adminId, string $token): void
    {
        $this->run(
            "UPDATE bookings SET status = 'approved', stock_reserved = 1, reviewed_by = ?, reviewed_at = UTC_TIMESTAMP(), ticket_token = ?
              WHERE id = ?",
            [$adminId, $token, $bookingId]
        );
    }

    public function reject(int $bookingId, int $adminId, string $reason, string $refundStatus): void
    {
        $this->run(
            "UPDATE bookings SET status = 'rejected', stock_reserved = 0, reviewed_by = ?, reviewed_at = UTC_TIMESTAMP(),
                    rejection_reason = ?, refund_status = ?
              WHERE id = ?",
            [$adminId, $reason, $refundStatus, $bookingId]
        );
    }

    public function markRefunded(int $bookingId, int $adminId): void
    {
        $this->run(
            "UPDATE bookings SET refund_status = 'refunded', refunded_by = ?, refunded_at = UTC_TIMESTAMP() WHERE id = ?",
            [$adminId, $bookingId]
        );
    }

    public function checkIn(int $bookingId, int $adminId): void
    {
        $this->run('UPDATE bookings SET checked_in_at = UTC_TIMESTAMP(), checked_in_by = ? WHERE id = ?', [$adminId, $bookingId]);
    }

    public function statistics(): array
    {
        $row = $this->run(
            "SELECT (SELECT COUNT(*) FROM events WHERE deleted_at IS NULL) AS totalEvents,
                    COALESCE(SUM(status IN ('pending', 'approved')), 0) AS totalBookings,
                    (SELECT COALESCE(SUM(i.quantity), 0) FROM booking_items i
                       JOIN bookings a ON a.id = i.booking_id WHERE a.status = 'approved') AS ticketsSold,
                    COALESCE(SUM(IF(status = 'approved', total_egp, 0)), 0) AS revenue,
                    COALESCE(SUM(status = 'pending'), 0) AS pendingPayments,
                    COALESCE(SUM(status = 'approved'), 0) AS approvedBookings,
                    COALESCE(SUM(status = 'rejected'), 0) AS rejectedBookings,
                    COALESCE(SUM(refund_status = 'due'), 0) AS refundsDue
               FROM bookings"
        )->fetch();
        return array_map('intval', $row);
    }
}
