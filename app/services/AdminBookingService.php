<?php
declare(strict_types=1);

namespace XP\Services;

use XP\Core\HttpException;
use XP\Repositories\BookingAdminRepositoryInterface;
use XP\Repositories\BookingRepositoryInterface;

/**
 * What admins do with bookings: review payments, record refunds, admit ticket
 * holders and read the figures. Nothing here happens automatically.
 */
final class AdminBookingService
{
    private const STATUSES = ['held', 'pending', 'approved', 'rejected', 'expired'];
    public const NOT_PENDING = 'Only a pending booking can be approved or rejected.';
    public const CANCELLED = 'This event was removed. Reject the payment and refund it.';
    public const NO_STOCK = 'The event has started or its tickets are gone. Reject the payment and refund it.';
    public const NO_REFUND = 'No refund is due for this booking.';

    public function __construct(
        private BookingRepositoryInterface $bookings,
        private BookingAdminRepositoryInterface $admin,
        private ProofStorage $proofs,
        private TicketStock $stock
    ) {
    }

    /**
     * @param array<mixed> $filters status, eventId (slug), q (code, customer, e-mail or event)
     * @return list<array<string,mixed>> newest first; holds and expired ones only when asked for
     */
    public function list(array $filters): array
    {
        $filters = array_filter(
            array_intersect_key($filters, array_flip(['status', 'eventId', 'q'])),
            fn (mixed $value): bool => is_string($value) && $value !== ''
        );
        if (isset($filters['status']) && !in_array($filters['status'], self::STATUSES, true)) {
            throw new HttpException(422, 'Unknown booking status.');
        }
        $this->stock->releaseExpired();
        return array_map(fn (int $id): array => $this->present($id), $this->admin->search($filters));
    }

    public function detail(string $code): array
    {
        $this->stock->releaseExpired();
        return $this->present($this->id($code));
    }

    /** @return array{body:string,type:string} the payment screenshot */
    public function proof(string $code): array
    {
        $proof = $this->admin->proofOf($this->id($code));
        $body = $proof === null ? null : $this->proofs->read($proof['stored_name']);
        if ($body === null) {
            throw new HttpException(404, 'There is no screenshot for this booking.');
        }
        return ['body' => $body, 'type' => $proof['mime_type']];
    }

    /** Creates the ticket. A booking without reserved tickets must get them first. */
    public function approve(int $adminId, string $code): array
    {
        return $this->decide($code, function (array $booking, array $event) use ($adminId): void {
            if ($event['deleted_at'] !== null) {
                throw new HttpException(409, self::CANCELLED);
            }
            if (!$booking['stock_reserved'] && !$this->stock->reserveAgain($booking['event_id'], $booking['id'], $event)) {
                throw new HttpException(409, self::NO_STOCK);
            }
            // random, so a ticket cannot be guessed from the booking or its number
            $this->admin->approve($booking['id'], $adminId, bin2hex(random_bytes(16)));
        });
    }

    /** @param array<mixed> $input reason (shown to the customer), moneyReceived */
    public function reject(int $adminId, string $code, array $input): array
    {
        $reason = is_string($input['reason'] ?? null) ? trim($input['reason']) : '';
        $errors = [];
        if ($reason === '' || !mb_check_encoding($reason, 'UTF-8') || mb_strlen($reason) > 100) {
            $errors['reason'] = 'Give a reason of up to 100 characters.';
        }
        if (!is_bool($input['moneyReceived'] ?? null)) {
            $errors['moneyReceived'] = 'Say whether the money arrived.';
        }
        if ($errors) {
            throw new HttpException(422, reset($errors), $errors);
        }
        return $this->decide($code, function (array $booking) use ($adminId, $reason, $input): void {
            if ($booking['stock_reserved']) {
                $this->stock->release($booking['event_id'], $booking['id']);
            }
            $this->admin->reject($booking['id'], $adminId, $reason, $input['moneyReceived'] ? 'due' : 'none');
        });
    }

    /** Records that the money was sent back by hand through InstaPay. */
    public function refund(int $adminId, string $code): array
    {
        $id = $this->id($code);
        $this->bookings->transaction(function () use ($adminId, $id): void {
            $this->bookings->lockBooking($id);
            if ($this->bookings->find($id)['refund_status'] !== 'due') {
                throw new HttpException(409, self::NO_REFUND);
            }
            $this->admin->markRefunded($id, $adminId);
        });
        return $this->present($id);
    }

    /**
     * Admits a whole booking once, by its QR ticket or its typed code.
     *
     * @return array{result:string,booking:?array<string,mixed>} result: admitted, already-used or invalid
     */
    public function checkIn(int $adminId, mixed $ticket): array
    {
        $id = is_string($ticket) ? $this->admin->findIdByCodeOrTicket(trim($ticket)) : null;
        if ($id === null) {
            return ['result' => 'invalid', 'booking' => null];
        }
        $result = $this->bookings->transaction(function () use ($adminId, $id): string {
            $this->bookings->lockBooking($id);
            $booking = $this->bookings->find($id);
            if ($booking['status'] !== 'approved' || $booking['event_deleted'] !== null) {
                return 'invalid';
            }
            if ($booking['checked_in_at'] !== null) {
                return 'already-used';
            }
            $this->admin->checkIn($id, $adminId);
            return 'admitted';
        });
        return ['result' => $result, 'booking' => $this->present($id)];
    }

    /** @return array<string,int> */
    public function statistics(): array
    {
        $this->stock->releaseExpired();
        return $this->admin->statistics();
    }

    /** Runs a decision on a pending booking, locked so it can be taken only once. */
    private function decide(string $code, callable $decision): array
    {
        $id = $this->id($code);
        $this->stock->releaseExpired();
        $this->bookings->transaction(function () use ($id, $decision): void {
            $event = $this->bookings->lockEvent($this->bookings->find($id)['event_id']);
            $this->bookings->lockBooking($id);
            $booking = $this->bookings->find($id);
            if ($booking['status'] !== 'pending') {
                throw new HttpException(409, self::NOT_PENDING);
            }
            $decision($booking, $event);
        });
        return $this->present($id);
    }

    private function id(string $code): int
    {
        return $this->admin->findIdByCodeOrTicket($code) ?? throw new HttpException(404, BookingService::NO_BOOKING);
    }

    /** The customer's view of a booking plus what a reviewer needs. */
    private function present(int $id): array
    {
        $booking = $this->bookings->find($id);
        return BookingService::present($booking) + [
            'customer' => ['name' => $booking['customer_name'], 'email' => $booking['customer_email']],
            'submittedAt' => BookingService::utc($booking['submitted_at']),
            'late' => $booking['submitted_at'] !== null && $booking['held_until'] !== null
                && $booking['submitted_at'] > $booking['held_until'],
            'eventStarted' => TicketStock::hasStarted($booking['event_date'], $booking['start_time']),
            'sameScreenshotAs' => $this->admin->sameScreenshot($id),      // a warning, never a decision
        ];
    }
}
