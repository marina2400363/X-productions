<?php
declare(strict_types=1);

namespace XP\Services;

use XP\Core\HttpException;
use XP\Repositories\EventRepositoryInterface;

/**
 * The public catalogue. Events are returned in the shape js/data.js already
 * uses, so the pages can switch to the API without being redesigned.
 * Text is returned as stored (not HTML-escaped): the page must escape it.
 */
final class EventService
{
    /** A ticket category shows "Only N left" from this many downwards. */
    public const LOW_STOCK = 60;

    public function __construct(private EventRepositoryInterface $events, private TicketStock $stock)
    {
    }

    /** @param array<mixed> $query */
    public function list(array $query): array
    {
        $filters = EventValidator::listFilters($query);
        if ($filters['category'] !== ''
            && !in_array($filters['category'], array_column($this->events->categories(), 'slug'), true)) {
            throw new HttpException(422, 'Please check the search filters.', ['category' => 'Unknown category.']);
        }

        $this->stock->releaseExpired();
        $rows = $this->events->findPublic($filters);
        $tiers = $this->events->ticketTypesFor(array_column($rows, 'id'));

        return array_map(fn (array $row): array => $this->summary($row, $tiers[$row['id']] ?? []), $rows);
    }

    public function detail(string $slug): array
    {
        if (!EventValidator::isSlug($slug)) {
            throw new HttpException(404, 'Event not found.');
        }
        $this->stock->releaseExpired();
        $row = $this->events->findPublicBySlug($slug);
        if ($row === null) {
            throw new HttpException(404, 'Event not found.');
        }
        $tiers = $this->events->ticketTypesFor([$row['id']]);

        return $this->summary($row, $tiers[$row['id']] ?? []) + [
            'doorsInfo' => $row['doors_info'] ?? '',
            'venueNote' => $row['venue_note'] ?? '',
            'description' => self::paragraphs($row['description']),
            'program' => self::program($this->events->programFor($row['id'])),
        ];
    }

    public function categories(): array
    {
        return [
            'categories' => array_map(
                // label: the filter button ("Concerts"); eventLabel: what one event is called
                fn (array $category): array => [
                    'key' => $category['slug'], 'label' => $category['name'], 'eventLabel' => $category['label'],
                ],
                $this->events->categories()
            ),
            'cities' => $this->events->publicCities(),
        ];
    }

    private function summary(array $row, array $tiers): array
    {
        $left = array_sum(array_column($tiers, 'quantity_available'));

        return [
            'id' => $row['slug'],       // the public identifier; database ids stay private
            'name' => $row['name'],
            'artist' => $row['artist'],
            'category' => $row['category_key'],
            'categoryLabel' => $row['category_name'],
            'city' => $row['city'],
            'date' => $row['event_date'],
            'time' => self::time($row['start_time']),
            'venue' => $row['venue'],
            'image' => $row['image'] ?? '',
            'status' => $row['status'] === 'sold-out' || $left === 0 ? 'sold-out' : 'on-sale',
            'featuredPosition' => $row['featured_position'],
            'tiers' => array_map([self::class, 'tier'], $tiers),
        ];
    }

    /** A stored ticket type as the pages use it; the admin list uses it too. */
    public static function tier(array $tier): array
    {
        $remaining = (int) $tier['quantity_available'];

        return [
            'id' => $tier['code'],
            'name' => $tier['name'],
            'price' => (int) $tier['price_egp'],
            'remaining' => $remaining,
            'note' => $tier['note'],
            'low' => $remaining > 0 && $remaining <= self::LOW_STOCK,
        ];
    }

    /** Stored schedule rows as the pages use them; the admin list uses it too. */
    public static function program(array $rows): array
    {
        return array_map(fn (array $row): array => ['time' => $row['time_label'], 'title' => $row['title']], $rows);
    }

    /** "20:00:00" as "8:00 PM", whatever time zone the server is set to. */
    public static function time(string $stored): string
    {
        return gmdate('g:i A', (int) strtotime('1970-01-01 ' . $stored . ' UTC'));
    }

    /** @return list<string> */
    public static function paragraphs(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R\s*\R/u', $text) ?: [])));
    }
}
