<?php
declare(strict_types=1);

namespace XP\Repositories;

/**
 * The catalogue as an admin sees it, drafts and soft-deleted events included.
 * Nothing here deletes an event or a ticket category, or writes to a booking.
 */
interface EventAdminRepositoryInterface
{
    /**
     * Runs $work in one transaction.
     *
     * @throws BusyException when the rows stay locked by someone else
     */
    public function transaction(callable $work): mixed;

    /** Deleted events are found too, so their address is never reused. */
    public function findId(string $slug): ?int;

    /**
     * Everything stored about events: ['event' => row, 'tiers' => all rows
     * including removed ones, 'program' => rows].
     *
     * @return list<array{event:array,tiers:list<array>,program:list<array>}>
     */
    public function all(): array;

    public function find(int $id): ?array;

    /** As find(), but locks the event and its ticket rows until the transaction ends. */
    public function lock(int $id): ?array;

    /** @return array<int,int> bookings per event id (expired checkouts not counted) */
    public function bookingCounts(): array;

    /** @return array<string,array{id:int,label:string}> keyed by category slug */
    public function categories(): array;

    /** @throws SlugTakenException */
    public function insert(array $columns): int;

    public function update(int $id, array $columns): void;

    /** @param list<array{time:string,title:string}> $rows */
    public function replaceProgram(int $eventId, array $rows): void;

    public function insertTier(int $eventId, array $columns): void;

    public function updateTier(int $tierId, array $columns): void;

    /** Hides a ticket category; its bookings keep pointing at it. */
    public function removeTier(int $tierId): void;

    public function softDelete(int $id): void;
}
