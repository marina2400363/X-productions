<?php
declare(strict_types=1);

namespace XP\Repositories;

use PDO;
use PDOException;

final class EventAdminRepository implements EventAdminRepositoryInterface
{
    use Queries;
    use Transactions;

    private const EVENT_COLUMNS = [
        'slug', 'category_id', 'category_label', 'name', 'artist', 'city', 'venue', 'venue_note',
        'doors_info', 'event_date', 'start_time', 'description', 'image', 'status',
    ];
    private const TIER_COLUMNS = [
        'code', 'name', 'note', 'price_egp', 'quantity_total', 'quantity_available', 'position', 'deleted_at',
    ];
    private const SELECT = 'SELECT e.id, e.slug, e.category_id, e.category_label, e.name, e.artist, e.city,
               e.venue, e.venue_note, e.doors_info, e.event_date, e.start_time, e.description, e.image,
               e.status, e.featured_position, e.deleted_at,
               c.slug AS category_key, COALESCE(e.category_label, c.label) AS category_name
          FROM events e
          JOIN categories c ON c.id = e.category_id';

    public function __construct(private PDO $pdo)
    {
    }

    public function findId(string $slug): ?int
    {
        $rows = $this->run('SELECT id FROM events WHERE slug = ?', [$slug])->fetchAll();
        return $rows ? (int) $rows[0]['id'] : null;
    }

    public function all(): array
    {
        $events = $this->run(self::SELECT . ' ORDER BY e.deleted_at IS NOT NULL, e.event_date, e.start_time, e.id')->fetchAll();
        $tiers = $this->grouped($this->run($this->tierSql('1 = 1'))->fetchAll());
        $program = $this->grouped($this->run($this->programSql('1 = 1'))->fetchAll());

        return array_map(fn (array $event): array => [
            'event' => $event,
            'tiers' => $tiers[$event['id']] ?? [],
            'program' => $program[$event['id']] ?? [],
        ], $events);
    }

    public function find(int $id): ?array
    {
        return $this->load($id, '');
    }

    public function lock(int $id): ?array
    {
        return $this->load($id, ' FOR UPDATE');
    }

    public function bookingCounts(): array
    {
        $counts = [];
        // a hold counts only while its time is running; expired ones are not bookings
        $sql = "SELECT event_id, COUNT(*) AS n FROM bookings
                 WHERE status IN ('pending', 'approved', 'rejected') OR (status = 'held' AND held_until > UTC_TIMESTAMP())
                 GROUP BY event_id";
        foreach ($this->run($sql)->fetchAll() as $row) {
            $counts[(int) $row['event_id']] = (int) $row['n'];
        }
        return $counts;
    }

    public function categories(): array
    {
        $categories = [];
        foreach ($this->run('SELECT id, slug, label FROM categories ORDER BY sort_order, id')->fetchAll() as $row) {
            $categories[$row['slug']] = ['id' => (int) $row['id'], 'label' => $row['label']];
        }
        return $categories;
    }

    public function insert(array $columns): int
    {
        try {
            $this->write('INSERT INTO events (%s) VALUES (%s)', self::EVENT_COLUMNS, $columns);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062 && str_contains($e->getMessage(), 'uq_events_slug')) {
                throw new SlugTakenException('That address is taken.', 0, $e);
            }
            throw $e;
        }
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, array $columns): void
    {
        // the slug is the event's public address and is never changed
        $this->change('events', array_diff(self::EVENT_COLUMNS, ['slug']), $columns, $id);
    }

    public function replaceProgram(int $eventId, array $rows): void
    {
        $this->run('DELETE FROM event_program_items WHERE event_id = ?', [$eventId]);
        $insert = $this->pdo->prepare(
            'INSERT INTO event_program_items (event_id, position, time_label, title) VALUES (?, ?, ?, ?)'
        );
        foreach (array_values($rows) as $i => $row) {
            $insert->execute([$eventId, $i + 1, $row['time'], $row['title']]);
        }
    }

    public function insertTier(int $eventId, array $columns): void
    {
        $this->write(
            'INSERT INTO ticket_types (%s) VALUES (%s)',
            [...self::TIER_COLUMNS, 'event_id'],
            $columns + ['event_id' => $eventId]
        );
    }

    public function updateTier(int $tierId, array $columns): void
    {
        $this->change('ticket_types', self::TIER_COLUMNS, $columns, $tierId);
    }

    public function removeTier(int $tierId): void
    {
        $this->run('UPDATE ticket_types SET deleted_at = UTC_TIMESTAMP() WHERE id = ?', [$tierId]);
    }

    public function softDelete(int $id): void
    {
        // a deleted event may not stay featured (chk_events_deleted_featured)
        $this->run('UPDATE events SET deleted_at = UTC_TIMESTAMP(), featured_position = NULL WHERE id = ?', [$id]);
    }

    /** Lock order is the one the booking design uses: event first, then ticket types. */
    private function load(int $id, string $lock): ?array
    {
        if ($lock !== '') {
            $this->run('SELECT id FROM events WHERE id = ?' . $lock, [$id]);
        }
        $events = $this->run(self::SELECT . ' WHERE e.id = ?', [$id])->fetchAll();
        if (!$events) {
            return null;
        }
        return [
            'event' => $events[0],
            'tiers' => $this->run($this->tierSql('event_id = ?') . $lock, [$id])->fetchAll(),
            'program' => $this->run($this->programSql('event_id = ?'), [$id])->fetchAll(),
        ];
    }

    private function tierSql(string $where): string
    {
        return 'SELECT id, event_id, ' . implode(', ', self::TIER_COLUMNS)
            . " FROM ticket_types WHERE {$where} ORDER BY event_id, position, id";
    }

    private function programSql(string $where): string
    {
        return "SELECT event_id, time_label, title FROM event_program_items WHERE {$where} ORDER BY event_id, position";
    }

    private function grouped(array $rows): array
    {
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[$row['event_id']][] = $row;
        }
        return $grouped;
    }

    /** Column names come only from the fixed lists above, never from the request. */
    private function write(string $sql, array $allowed, array $columns): void
    {
        $columns = array_intersect_key($columns, array_flip($allowed));
        $sql = sprintf($sql, implode(', ', array_keys($columns)), implode(', ', array_fill(0, count($columns), '?')));
        $this->run($sql, array_values($columns));
    }

    private function change(string $table, array $allowed, array $columns, int $id): void
    {
        $columns = array_intersect_key($columns, array_flip($allowed));
        $set = implode(', ', array_map(fn (string $name): string => "{$name} = ?", array_keys($columns)));
        $this->run("UPDATE {$table} SET {$set} WHERE id = ?", [...array_values($columns), $id]);
    }
}
