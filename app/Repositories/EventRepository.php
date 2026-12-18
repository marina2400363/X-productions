<?php
declare(strict_types=1);

namespace XP\Repositories;

use PDO;

final class EventRepository implements EventRepositoryInterface
{
    use Queries;

    private const SELECT = 'SELECT e.id, e.slug, e.name, e.artist, e.city, e.venue, e.venue_note, e.doors_info,
               e.event_date, e.start_time, e.description, e.image, e.status, e.featured_position,
               c.slug AS category_key, COALESCE(e.category_label, c.label) AS category_name
          FROM events e
          JOIN categories c ON c.id = e.category_id';

    private const VISIBLE = "e.deleted_at IS NULL AND e.status <> 'draft'
           AND EXISTS (SELECT 1 FROM ticket_types a WHERE a.event_id = e.id AND a.deleted_at IS NULL)";

    private const CHEAPEST = '(SELECT MIN(p.price_egp) FROM ticket_types p WHERE p.event_id = e.id AND p.deleted_at IS NULL)';

    /** Only these texts are ever put after ORDER BY. */
    private const ORDER = [
        'date'       => 'e.event_date, e.start_time, e.id',
        'price-asc'  => self::CHEAPEST . ' ASC, e.event_date, e.id',
        'price-desc' => self::CHEAPEST . ' DESC, e.event_date, e.id',
    ];

    public function __construct(private PDO $pdo)
    {
    }

    public function findPublic(array $filters): array
    {
        $where = [self::VISIBLE];
        $values = [];
        if ($filters['category'] !== '') {
            $where[] = 'c.slug = ?';
            $values[] = $filters['category'];
        }
        if ($filters['city'] !== '') {
            $where[] = 'e.city = ?';
            $values[] = $filters['city'];
        }
        if ($filters['q'] !== '') {
            // the same fields, joined the same way, as the search box on the events page
            $where[] = "CONCAT_WS(' ', e.name, e.artist, COALESCE(e.category_label, c.label), e.venue, e.city) LIKE ?";
            $values[] = '%' . addcslashes($filters['q'], '\\%_') . '%';
        }
        $order = self::ORDER[$filters['sort']] ?? self::ORDER['date'];

        $statement = $this->run(self::SELECT . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY ' . $order, $values);
        return array_map([$this, 'typed'], $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    public function findPublicBySlug(string $slug): ?array
    {
        $row = $this->run(self::SELECT . ' WHERE e.slug = ? AND ' . self::VISIBLE, [$slug])->fetch();
        return $row ? $this->typed($row) : null;
    }

    public function ticketTypesFor(array $eventIds): array
    {
        if ($eventIds === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($eventIds), '?'));
        $statement = $this->run(
            "SELECT event_id, code, name, note, price_egp, quantity_available
               FROM ticket_types
              WHERE deleted_at IS NULL AND event_id IN ({$marks})
              ORDER BY event_id, position, id",
            $eventIds
        );

        $grouped = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $grouped[(int) $row['event_id']][] = [
                'code' => $row['code'],
                'name' => $row['name'],
                'note' => $row['note'],
                'price_egp' => (int) $row['price_egp'],
                'quantity_available' => (int) $row['quantity_available'],
            ];
        }
        return $grouped;
    }

    public function programFor(int $eventId): array
    {
        return $this->run(
            'SELECT time_label, title FROM event_program_items WHERE event_id = ? ORDER BY position',
            [$eventId]
        )->fetchAll();
    }

    public function categories(): array
    {
        return $this->pdo->query('SELECT slug, name, label FROM categories ORDER BY sort_order, id')
            ->fetchAll(PDO::FETCH_ASSOC);
    }

    public function publicCities(): array
    {
        return $this->pdo->query('SELECT DISTINCT e.city FROM events e WHERE ' . self::VISIBLE . ' ORDER BY e.city')
            ->fetchAll(PDO::FETCH_COLUMN);
    }

    private function typed(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['featured_position'] = $row['featured_position'] === null ? null : (int) $row['featured_position'];
        return $row;
    }
}
