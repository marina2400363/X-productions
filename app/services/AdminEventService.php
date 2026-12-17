<?php
declare(strict_types=1);

namespace XP\Services;

use XP\Core\HttpException;
use XP\Repositories\EventAdminRepositoryInterface;
use XP\Repositories\SlugTakenException;

/**
 * Creating, editing and soft-deleting events.
 *
 * Every change to an existing event names the version the admin was looking at.
 * The version covers the ticket stock too, so a save is refused if anything,
 * including a ticket sale, happened in between.
 */
final class AdminEventService
{
    private const STALE = 'This event has changed since you opened it. Reload it and try again.';
    private const ACCENTS = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'ç' => 'c', 'è' => 'e', 'é' => 'e',
        'ê' => 'e', 'ë' => 'e', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ñ' => 'n', 'ò' => 'o',
        'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
    ];

    public function __construct(
        private EventAdminRepositoryInterface $events,
        private TicketStock $stock
    ) {
    }

    public function list(): array
    {
        $this->stock->releaseExpired();
        $counts = $this->events->bookingCounts();
        return array_map(
            fn (array $record): array => $this->present($record, $counts),
            $this->events->all()
        );
    }

    public function show(string $slug): array
    {
        $this->stock->releaseExpired();
        $record = $this->events->find($this->idOf($slug));
        return $this->present($record, $this->events->bookingCounts());
    }

    public function create(array $input): array
    {
        $data = EventValidator::event($input);
        $category = $this->category($data['category']);

        for ($attempt = 1; ; $attempt++) {
            $slug = $this->freeSlug($data['name']);
            try {
                $this->events->transaction(function () use ($data, $category, $slug): void {
                    $columns = $this->columns($data, $category) + [
                        'slug' => $slug, 'artist' => '', 'city' => 'Cairo', 'venue_note' => null,
                        'doors_info' => null, 'image' => null, 'description' => EventValidator::NO_DESCRIPTION,
                        'category_label' => null,
                    ];
                    $id = $this->events->insert($columns);
                    $this->saveTiers($id, $data['tiers'], []);
                    $this->events->replaceProgram($id, $data['program'] ?? []);
                });
                return $this->show($slug);
            } catch (SlugTakenException $e) {
                if ($attempt >= 3) {
                    throw new HttpException(409, 'Another event was just created with this name. Try again.');
                }
            }
        }
    }

    public function update(string $slug, array $input): array
    {
        $version = EventValidator::version($input);
        $data = EventValidator::event($input);
        $category = $this->category($data['category']);

        $this->change($slug, $version, function (array $record) use ($data, $category): void {
            $event = $record['event'];
            $columns = $this->columns($data, $category);
            // keep a special label (such as "Comedy") until the category itself changes
            if (!array_key_exists('category_label', $columns) && (int) $event['category_id'] !== $category['id']) {
                $columns['category_label'] = null;
            }
            $id = (int) $event['id'];
            $this->events->update($id, $columns);
            $this->saveTiers($id, $data['tiers'], $record['tiers']);
            if (array_key_exists('program', $data)) {
                $this->events->replaceProgram($id, $data['program']);
            }
        });

        return $this->show($slug);
    }

    public function changeStatus(string $slug, array $input): array
    {
        $version = EventValidator::version($input);
        $status = EventValidator::status($input);

        $this->change($slug, $version, function (array $record) use ($status): void {
            if ($status !== 'draft' && self::active($record['tiers']) === []) {
                throw new HttpException(422, 'Add a ticket category before publishing this event.', [
                    'status' => 'This event has no ticket category.',
                ]);
            }
            $this->events->update((int) $record['event']['id'], ['status' => $status]);
        });

        return $this->show($slug);
    }

    public function delete(string $slug, array $input): array
    {
        $version = EventValidator::version($input);
        $this->change($slug, $version, fn (array $record) => $this->events->softDelete((int) $record['event']['id']));

        return $this->show($slug);
    }

    /** Locks the event, checks nobody else changed it, then applies $apply. */
    private function change(string $slug, string $version, callable $apply): void
    {
        $id = $this->idOf($slug);
        $this->stock->releaseExpired();                 // must run outside a transaction
        $this->events->transaction(function () use ($id, $version, $apply): void {
            $record = $this->events->lock($id);
            if ($record['event']['deleted_at'] !== null) {
                throw new HttpException(409, 'This event has been deleted.');
            }
            if (!hash_equals(self::versionOf($record), $version)) {
                throw new HttpException(409, self::STALE);
            }
            $apply($record);
        });
    }

    private function idOf(string $slug): int
    {
        $id = EventValidator::isSlug($slug) ? $this->events->findId($slug) : null;
        if ($id === null) {
            throw new HttpException(404, 'Event not found.');
        }
        return $id;
    }

    /** @return array{id:int,label:string} */
    private function category(string $key): array
    {
        $category = $this->events->categories()[$key] ?? null;
        if ($category === null) {
            throw new HttpException(422, 'Please check the event details.', ['category' => 'Unknown category.']);
        }
        return $category;
    }

    /** The database columns for the fields that were sent. */
    private function columns(array $data, array $category): array
    {
        $columns = [
            'category_id' => $category['id'],
            'name' => $data['name'],
            'venue' => $data['venue'],
            'event_date' => $data['date'],
            'start_time' => $data['time'],
            'status' => $data['status'],
        ];
        $optional = [
            'artist' => 'artist', 'city' => 'city', 'venueNote' => 'venue_note', 'doorsInfo' => 'doors_info',
            'image' => 'image', 'description' => 'description', 'categoryLabel' => 'category_label',
        ];
        foreach ($optional as $field => $column) {
            if (array_key_exists($field, $data)) {
                $columns[$column] = $data[$field];
            }
        }
        if (($columns['category_label'] ?? null) === $category['label']) {
            $columns['category_label'] = null;
        }
        return $columns;
    }

    /**
     * "remaining" is what is still for sale. Tickets already reserved (held,
     * pending or approved) are added back on top, so they can never be sold twice.
     */
    private function saveTiers(int $eventId, array $tiers, array $stored): void
    {
        $byCode = array_column($stored, null, 'code');
        $kept = [];

        foreach ($tiers as $i => $tier) {
            $columns = [
                'name' => $tier['name'], 'note' => $tier['note'], 'price_egp' => $tier['price'],
                'position' => $i + 1, 'quantity_available' => $tier['remaining'], 'deleted_at' => null,
            ];
            if ($tier['id'] !== null) {
                $row = $byCode[$tier['id']] ?? null;
                if ($row === null || $row['deleted_at'] !== null) {
                    throw new HttpException(422, 'Please check the event details.', [
                        "tiers.{$i}.id" => 'This ticket category does not belong to the event.',
                    ]);
                }
            } else {
                $code = self::slugify($tier['name'], 'ticket', 50);
                $row = $byCode[$code] ?? null;
                // a removed category with the same name comes back, with its reservations
                if ($row === null || $row['deleted_at'] === null || isset($kept[$code])) {
                    $row = null;
                    for ($n = 2, $base = $code; isset($byCode[$code]) || isset($kept[$code]); $n++) {
                        $code = "{$base}-{$n}";
                    }
                    $kept[$code] = true;
                    $this->events->insertTier($eventId, $columns + ['code' => $code, 'quantity_total' => $tier['remaining']]);
                    continue;
                }
            }
            $reserved = (int) $row['quantity_total'] - (int) $row['quantity_available'];
            $kept[$row['code']] = true;
            $this->events->updateTier((int) $row['id'], $columns + ['quantity_total' => $tier['remaining'] + $reserved]);
        }

        foreach (self::active($stored) as $row) {
            if (!isset($kept[$row['code']])) {
                $this->events->removeTier((int) $row['id']);
            }
        }
    }

    /** A name built from the event's, never used before, deleted events included. */
    private function freeSlug(string $name): string
    {
        $base = self::slugify($name, 'event', 70);
        for ($n = 2, $slug = $base; $this->events->findId($slug) !== null; $n++) {
            $slug = "{$base}-{$n}";
        }
        return $slug;
    }

    public static function slugify(string $text, string $fallback, int $max): string
    {
        $text = strtr(mb_strtolower($text), self::ACCENTS);
        $slug = trim(substr(trim((string) preg_replace('/[^a-z0-9]+/', '-', $text), '-'), 0, $max), '-');
        return $slug === '' ? $fallback : $slug;
    }

    /** A fingerprint of everything stored about the event. */
    public static function versionOf(array $record): string
    {
        $event = $record['event'];
        unset($event['category_key'], $event['category_name']);
        $strings = fn (array $row): array => array_map(fn ($v) => $v === null ? null : (string) $v, $row);

        return hash('sha256', (string) json_encode([
            $strings($event),
            array_map($strings, $record['tiers']),
            array_map($strings, $record['program']),
        ]));
    }

    private static function active(array $tiers): array
    {
        return array_values(array_filter($tiers, fn (array $tier): bool => $tier['deleted_at'] === null));
    }

    private function present(array $record, array $bookingCounts): array
    {
        $event = $record['event'];
        $tiers = self::active($record['tiers']);
        $left = array_sum(array_column($tiers, 'quantity_available'));

        return [
            'id' => $event['slug'],
            'name' => $event['name'],
            'artist' => $event['artist'],
            'category' => $event['category_key'],
            'categoryLabel' => $event['category_name'],
            'city' => $event['city'],
            'date' => $event['event_date'],
            'time' => EventService::time($event['start_time']),
            'venue' => $event['venue'],
            'venueNote' => $event['venue_note'] ?? '',
            'doorsInfo' => $event['doors_info'] ?? '',
            'image' => $event['image'] ?? '',
            'description' => EventService::paragraphs($event['description']),
            'program' => EventService::program($record['program']),
            'status' => $event['status'],
            'soldOut' => $event['status'] === 'sold-out' || ($tiers !== [] && $left == 0),
            'featuredPosition' => $event['featured_position'] === null ? null : (int) $event['featured_position'],
            'deleted' => $event['deleted_at'] !== null,
            'complete' => $tiers !== [],
            'bookings' => $bookingCounts[(int) $event['id']] ?? 0,
            'version' => self::versionOf($record),
            'tiers' => array_map(fn (array $tier): array => EventService::tier($tier) + [
                'reserved' => (int) $tier['quantity_total'] - (int) $tier['quantity_available'],
            ], $tiers),
        ];
    }
}
