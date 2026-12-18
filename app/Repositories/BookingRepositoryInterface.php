<?php
declare(strict_types=1);

namespace XP\Repositories;

/**
 * Bookings, ticket stock and payment proofs. Changes run inside transaction(),
 * locking in this order: user, event, booking, ticket types. transaction()
 * cannot be nested.
 */
interface BookingRepositoryInterface
{
    /** @throws BusyException when the rows stay locked by someone else */
    public function transaction(callable $work): mixed;

    /** Makes one customer's requests wait for each other. */
    public function lockUser(int $userId): void;

    /** The booking an earlier request with this key created. */
    public function findByKey(int $userId, string $key): ?int;

    /** The event, share-locked so it cannot be changed while tickets are reserved. */
    public function lockEvent(int $eventId): ?array;

    /** The customer's unfinished hold for this event, locked. */
    public function findHold(int $userId, int $eventId): ?int;

    /** @return array<int,int> ticket type id => quantity, in id order */
    public function quantities(int $bookingId): array;

    /** @return array<int,array<string,mixed>> the event's ticket types by id, locked */
    public function lockTicketTypes(int $eventId): array;

    public function lockBooking(int $bookingId): void;

    /** @return list<int> holds whose deadline has passed, oldest first; not locked */
    public function overdueHolds(): array;

    /** A booking of this customer only. */
    public function findIdByCode(int $userId, string $code): ?int;

    /** @return list<int> the customer's bookings, newest first */
    public function idsFor(int $userId): array;

    /** @param array<string,mixed> $file as ProofStorage::store() returns it */
    public function insertProof(int $bookingId, array $file): void;

    public function markPending(int $bookingId, bool $stockReserved): void;

    /** False, and nothing changes, when fewer tickets than that are left. */
    public function takeStock(int $ticketTypeId, int $quantity): bool;

    public function returnStock(int $ticketTypeId, int $quantity): void;

    /** Ends a hold. The caller returns its stock. */
    public function expire(int $bookingId): void;

    /**
     * @param array<string,mixed> $booking user_id, event, total_egp, idempotency_key
     * @param list<array{type:array<string,mixed>,quantity:int}> $lines
     * @param ?string $deadline kept from the hold this one replaces; otherwise now + $seconds
     */
    public function insertHold(array $booking, array $lines, int $seconds, ?string $deadline = null): int;

    /** @return array<string,mixed> the booking with its event, customer, proof, live, seconds_left and items */
    public function find(int $bookingId): array;
}
