<?php
declare(strict_types=1);

namespace XP\Repositories;

/**
 * Read access to the catalogue as visitors see it: drafts, soft-deleted events
 * and events without a ticket category are never returned.
 */
interface EventRepositoryInterface
{
    /**
     * @param array{q:string,category:string,city:string,sort:string} $filters
     *        already validated; empty strings mean "no filter"
     * @return list<array<string,mixed>> event rows with category_key and category_name
     */
    public function findPublic(array $filters): array;

    public function findPublicBySlug(string $slug): ?array;

    /**
     * Active ticket categories of several events.
     *
     * @param list<int> $eventIds
     * @return array<int,list<array{code:string,name:string,note:string,price_egp:int,quantity_available:int}>>
     */
    public function ticketTypesFor(array $eventIds): array;

    /** @return list<array{time_label:string,title:string}> */
    public function programFor(int $eventId): array;

    /** @return list<array{slug:string,name:string,label:string}> in display order */
    public function categories(): array;

    /** @return list<string> cities that have at least one visible event */
    public function publicCities(): array;
}
