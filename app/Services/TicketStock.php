<?php
declare(strict_types=1);

namespace XP\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDOException;
use XP\Repositories\BookingRepositoryInterface;
use XP\Repositories\BusyException;

/**
 * The ticket stock rules. release() and reserveAgain() run inside a transaction
 * of the caller, which has locked the booking; releaseExpired() runs its own.
 */
final class TicketStock
{
    public function __construct(private BookingRepositoryInterface $bookings)
    {
    }

    /**
     * Ends every hold whose 30 minutes have run out and puts its tickets back on
     * sale. Services call this before they read or change availability.
     *
     * Each hold is locked and checked again, so of several requests arriving
     * together only one returns its stock: the others wait, then find it expired.
     *
     * @return int how many holds this call expired
     */
    public function releaseExpired(): int
    {
        $released = 0;
        foreach ($this->bookings->overdueHolds() as $id) {
            try {
                $released += $this->bookings->transaction(function () use ($id): int {
                    $this->bookings->lockBooking($id);
                    $booking = $this->bookings->find($id);
                    if ($booking['status'] !== 'held' || $booking['live']) {
                        return 0;
                    }
                    $this->release($booking['event_id'], $id);
                    $this->bookings->expire($id);
                    return 1;
                });
            } catch (BusyException | PDOException $e) {
                // nothing was changed for this hold, and the next request tries it again
                error_log('X-Productions: expiring a hold failed (' . $e->getMessage() . ')');
            }
        }
        return $released;
    }

    /** Puts a booking's tickets back on sale. The caller changes its status. */
    public function release(int $eventId, int $bookingId): void
    {
        $this->bookings->lockTicketTypes($eventId);
        foreach ($this->bookings->quantities($bookingId) as $typeId => $quantity) {
            $this->bookings->returnStock($typeId, $quantity);
        }
    }

    /**
     * For a late payment: takes all of the booking's tickets again, or none.
     * Never for an event that has started or is not on sale.
     */
    public function reserveAgain(int $eventId, int $bookingId, array $event): bool
    {
        if (!self::isOpen($event)) {
            return false;
        }
        $types = $this->bookings->lockTicketTypes($eventId);
        $wanted = $this->bookings->quantities($bookingId);
        foreach ($wanted as $typeId => $quantity) {
            if ($types[$typeId]['deleted_at'] !== null || $types[$typeId]['quantity_available'] < $quantity) {
                return false;
            }
        }
        foreach ($wanted as $typeId => $quantity) {
            $this->bookings->takeStock($typeId, $quantity);
        }
        return true;
    }

    /** Whether new tickets may be reserved: published, on sale and not started. */
    public static function isOpen(array $event): bool
    {
        return $event['deleted_at'] === null && $event['status'] === 'on-sale'
            && !self::hasStarted($event['event_date'], $event['start_time']);
    }

    /** Event dates and times are Cairo local time. */
    public static function hasStarted(string $date, string $time): bool
    {
        $now = (new DateTimeImmutable('now', new DateTimeZone('Africa/Cairo')))->format('Y-m-d H:i:s');
        return "{$date} {$time}" <= $now;
    }
}
