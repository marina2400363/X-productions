<?php
declare(strict_types=1);

namespace XP\Services;

use XP\Core\HttpException;
use XP\Core\QrCode;
use XP\Repositories\BookingRepositoryInterface;
use XP\Repositories\EventRepositoryInterface;

/**
 * Customer bookings. Opening checkout reserves the chosen tickets for 30 minutes;
 * uploading the payment screenshot turns that hold into a booking waiting for
 * review. Prices and totals always come from the database, never from the browser.
 * Holds that ran out are released first (TicketStock::releaseExpired).
 */
final class BookingService
{
    public const HOLD_SECONDS = 1800;
    public const MAX_PER_TYPE = 8;
    public const MAX_PER_BOOKING = 10;

    public const NOT_FOUND = 'Event not found.';
    public const UNAVAILABLE = 'This event is not open for booking.';
    public const WRONG_TYPE = 'Those tickets are not sold for this event.';
    public const SOLD_OUT = 'Not enough tickets are left.';
    public const LIMITS = 'Choose 1 to 10 tickets, at most 8 of one type.';
    public const NO_BOOKING = 'Booking not found.';
    public const ALREADY_SENT = 'A screenshot was already uploaded for this booking.';
    public const REPLACED = 'You changed this reservation. Upload the screenshot to the newer one.';
    public const NO_TICKET = 'Your ticket appears once the payment is approved.';

    public function __construct(
        private BookingRepositoryInterface $bookings,
        private EventRepositoryInterface $events,
        private ProofStorage $proofs,
        private TicketStock $stock,
        private int $holdSeconds = self::HOLD_SECONDS
    ) {
    }

    /**
     * @param array<mixed> $input eventId (slug), quantities {ticket code: number}, idempotencyKey
     * @return array{0:array<string,mixed>,1:bool} the booking, and whether it was created now
     */
    public function hold(int $userId, array $input): array
    {
        [$slug, $quantities, $key] = self::read($input);
        $this->stock->releaseExpired();                 // must run outside the transaction
        return $this->bookings->transaction(fn (): array => $this->reserve($userId, $slug, $quantities, $key));
    }

    /** @return list<array<string,mixed>> the customer's bookings, newest first */
    public function list(int $userId): array
    {
        $this->stock->releaseExpired();
        return array_map(fn (int $id): array => self::present($this->bookings->find($id)), $this->bookings->idsFor($userId));
    }

    public function detail(int $userId, string $code): array
    {
        $this->stock->releaseExpired();
        return self::present($this->bookings->find($this->own($userId, $code)));
    }

    /** The QR ticket of an approved booking: one code for all of its tickets. */
    public function ticket(int $userId, string $code): string
    {
        $booking = $this->bookings->find($this->own($userId, $code));
        if ($booking['status'] !== 'approved') {
            throw new HttpException(409, self::NO_TICKET);
        }
        return QrCode::svg($booking['ticket_token']);
    }

    /**
     * Attaches the payment screenshot. A late one (the hold ran out) is kept too,
     * and its tickets are reserved again only if they are still there.
     *
     * @param ?array<string,mixed> $upload from Request::file()
     * @return array{0:array<string,mixed>,1:bool} the booking, and whether the file was stored now
     */
    public function submitProof(int $userId, string $code, ?array $upload): array
    {
        $this->stock->releaseExpired();
        $id = $this->own($userId, $code);             // before anything is written to disk
        $file = $this->proofs->store($upload);
        $stored = false;
        try {
            [$booking, $stored] = $this->bookings->transaction(fn (): array => $this->attach($userId, $id, $file));
        } finally {
            if (!$stored) {
                $this->proofs->delete($file['stored_name']);      // refused or repeated: keep no spare file
            }
        }
        return [$booking, $stored];
    }

    /** Another customer's booking is answered like one that does not exist. */
    private function own(int $userId, string $code): int
    {
        return $this->bookings->findIdByCode($userId, $code) ?? throw new HttpException(404, self::NO_BOOKING);
    }

    /** @param array<string,mixed> $file */
    private function attach(int $userId, int $id, array $file): array
    {
        $this->bookings->lockUser($userId);
        $event = $this->bookings->lockEvent($this->bookings->find($id)['event_id']);
        $this->bookings->lockBooking($id);
        $booking = $this->bookings->find($id);

        if ($booking['status'] === 'replaced') {
            throw new HttpException(409, self::REPLACED);
        }
        if ($booking['status'] !== 'held' && $booking['status'] !== 'expired') {
            if ($booking['proof_sha256'] === $file['sha256']) {
                return [self::present($booking), false];    // the same upload sent again
            }
            throw new HttpException(409, self::ALREADY_SENT);
        }

        $reserved = $booking['status'] === 'held' && $booking['live'];
        if (!$reserved) {
            // late: give back anything this hold still has, then try again
            if ($booking['stock_reserved']) {
                $this->stock->release($booking['event_id'], $id);
            }
            $reserved = $this->stock->reserveAgain($booking['event_id'], $id, $event);
        }
        $this->bookings->insertProof($id, $file);
        $this->bookings->markPending($id, $reserved);
        return [self::present($this->bookings->find($id)), true];
    }

    /** @param array<string,int> $quantities */
    private function reserve(int $userId, string $slug, array $quantities, string $key): array
    {
        $this->bookings->lockUser($userId);

        // the same request again (double click, retry): answer with what it made
        $repeat = $this->bookings->findByKey($userId, $key);
        if ($repeat !== null) {
            $booking = $this->bookings->find($repeat);
            $made = array_column($booking['items'], 'quantity', 'code');
            if ($booking['slug'] !== $slug || $made != $quantities) {
                throw new HttpException(409, 'This request was already used. Reload the page and try again.');
            }
            return [self::present($booking), false];
        }

        $found = $this->events->findPublicBySlug($slug) ?? throw new HttpException(404, self::NOT_FOUND);
        $event = $this->bookings->lockEvent($found['id']);
        if ($event === null || !TicketStock::isOpen($event)) {
            throw new HttpException(409, self::UNAVAILABLE);
        }

        $types = $this->bookings->lockTicketTypes($event['id']);
        $byCode = array_column($types, null, 'code');
        $wanted = [];
        $lines = [];
        $total = 0;
        foreach ($quantities as $code => $quantity) {
            $type = $byCode[$code] ?? null;
            if ($type === null || $type['deleted_at'] !== null) {
                throw new HttpException(422, self::WRONG_TYPE, ['quantities' => self::WRONG_TYPE]);
            }
            $wanted[$type['id']] = $quantity;
            $lines[] = ['type' => $type, 'quantity' => $quantity];
            $total += $quantity * $type['price_egp'];
        }

        $deadline = null;
        $old = $this->bookings->findHold($userId, $event['id']);
        if ($old !== null) {
            $previous = $this->bookings->find($old);
            if ($previous['live']) {
                if ($this->bookings->quantities($old) == $wanted) {
                    return [self::present($previous), false];       // reload: the same hold
                }
                $deadline = $previous['held_until'];                // changing tickets never adds time
            }
            $this->stock->release($event['id'], $old);
            $this->bookings->expire($old);
        }

        ksort($wanted);
        foreach ($wanted as $typeId => $quantity) {
            if (!$this->bookings->takeStock($typeId, $quantity)) {
                throw new HttpException(409, self::SOLD_OUT);    // rolls back, so an earlier hold is kept
            }
        }

        $id = $this->bookings->insertHold(
            ['user_id' => $userId, 'event' => $event, 'total_egp' => $total, 'idempotency_key' => $key],
            $lines,
            $this->holdSeconds,
            $deadline
        );
        return [self::present($this->bookings->find($id)), true];
    }

    /** Checks the request. @return array{0:string,1:array<string,int>,2:string} */
    private static function read(array $input): array
    {
        $slug = $input['eventId'] ?? null;
        if (!is_string($slug) || !EventValidator::isSlug($slug)) {
            throw new HttpException(422, 'Choose an event.', ['eventId' => 'Choose an event.']);
        }
        $key = $input['idempotencyKey'] ?? null;
        if (!is_string($key) || !preg_match('/^[0-9a-f-]{36}$/Di', $key)) {
            throw new HttpException(422, 'Reload the page and try again.', ['idempotencyKey' => 'A request id is required.']);
        }

        $bad = new HttpException(422, self::LIMITS, ['quantities' => self::LIMITS]);
        $quantities = $input['quantities'] ?? null;
        if (!is_array($quantities) || count($quantities) > self::MAX_PER_BOOKING) {
            throw $bad;
        }
        foreach ($quantities as $quantity) {
            if (!is_int($quantity) || $quantity < 0 || $quantity > self::MAX_PER_TYPE) {
                throw $bad;
            }
        }
        $quantities = array_filter($quantities);       // types left at zero
        $total = array_sum($quantities);
        if ($total < 1 || $total > self::MAX_PER_BOOKING) {
            throw $bad;
        }
        return [$slug, $quantities, $key];
    }

    public static function utc(?string $stored): ?string
    {
        return $stored === null ? null : str_replace(' ', 'T', $stored) . 'Z';
    }

    /** A stored booking as the pages use it. @param array<string,mixed> $booking */
    public static function present(array $booking): array
    {
        return [
            'code' => $booking['code'],
            'status' => $booking['status'],
            'eventId' => $booking['slug'],
            'eventName' => $booking['event_name'],
            'date' => $booking['event_date'],
            'time' => EventService::time($booking['start_time']),
            'venue' => $booking['venue'],
            'total' => $booking['total_egp'],
            'quantity' => array_sum(array_column($booking['items'], 'quantity')),
            'heldUntil' => self::utc($booking['held_until']),
            'secondsLeft' => $booking['status'] === 'held' ? (int) $booking['seconds_left'] : 0,
            'ticketsReserved' => (bool) $booking['stock_reserved'],
            'rejectionReason' => $booking['rejection_reason'],
            'refundStatus' => $booking['refund_status'],
            'checkedInAt' => self::utc($booking['checked_in_at']),
            'items' => array_map(fn (array $item): array => [
                'id' => $item['code'],
                'name' => $item['ticket_type_name'],
                'price' => $item['unit_price_egp'],
                'qty' => $item['quantity'],
            ], $booking['items']),
        ];
    }
}
