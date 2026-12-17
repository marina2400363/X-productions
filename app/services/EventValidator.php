<?php
declare(strict_types=1);

namespace XP\Services;

use XP\Core\HttpException;

/** Server-side rules for what may be asked of the events API. */
final class EventValidator
{
    private const SORTS = ['date', 'price-asc', 'price-desc'];
    private const MAX_SEARCH = 80;
    private const MAX_CITY = 80;

    public const NO_DESCRIPTION = 'More details coming soon.';
    private const STATUSES = ['on-sale', 'sold-out', 'draft'];
    private const MAX_TIERS = 10;
    private const MAX_PROGRAM = 30;
    private const MAX_PRICE = 1000000;
    private const MAX_STOCK = 100000;

    /**
     * @param array<mixed> $query the raw query string values
     * @return array{q:string,category:string,city:string,sort:string}
     */
    public static function listFilters(array $query): array
    {
        $errors = [];
        $values = [];
        foreach (['q', 'category', 'city', 'sort'] as $key) {
            $value = $query[$key] ?? '';
            // ?q[]=x arrives as an array
            if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x1F\x7F]/', $value)) {
                $errors[$key] = 'This filter is not valid.';
                $value = '';
            }
            $values[$key] = trim($value);
        }

        if (mb_strlen($values['q']) > self::MAX_SEARCH) {
            $errors['q'] = 'Search for at most ' . self::MAX_SEARCH . ' characters.';
        }
        if (mb_strlen($values['city']) > self::MAX_CITY) {
            $errors['city'] = 'This city name is too long.';
        }
        if ($values['category'] === 'all') {
            $values['category'] = '';
        }
        if ($values['category'] !== '' && !preg_match('/^[a-z0-9-]{1,30}$/D', $values['category'])) {
            $errors['category'] = 'Unknown category.';
        }
        if ($values['sort'] === '') {
            $values['sort'] = 'date';
        }
        if (!in_array($values['sort'], self::SORTS, true)) {
            $errors['sort'] = 'Sort by date, price-asc or price-desc.';
        }

        if ($errors !== []) {
            throw new HttpException(422, 'Please check the search filters.', $errors);
        }
        return $values;
    }

    /**
     * Checks a new or edited event. Required: name, category, date, time, venue,
     * status, tiers. The other fields are returned only when they were sent, so
     * an edit keeps what it does not mention.
     *
     * @param array<mixed> $input
     */
    public static function event(array $input): array
    {
        $errors = [];
        $data = [
            'name' => self::text($input['name'] ?? null, 'name', 2, 150, $errors),
            'venue' => self::text($input['venue'] ?? null, 'venue', 2, 150, $errors),
            'category' => self::text($input['category'] ?? null, 'category', 1, 30, $errors),
        ];

        $date = $input['date'] ?? null;
        if (!is_string($date) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $m)
            || !checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || $m[1] < 2000 || $m[1] > 2100) {
            $errors['date'] = 'Enter a real date (YYYY-MM-DD).';
        }
        $data['date'] = $date;

        $time = $input['time'] ?? null;
        if (!is_string($time) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $time)) {
            $errors['time'] = 'Enter a start time (HH:MM, 24-hour).';
            $time = '00:00';
        }
        $data['time'] = "{$time}:00";

        $status = $input['status'] ?? null;
        if (!in_array($status, self::STATUSES, true)) {
            $errors['status'] = 'Choose on-sale, sold-out or draft.';
        }
        $data['status'] = $status;

        foreach (['artist' => 150, 'city' => 80, 'venueNote' => 255, 'doorsInfo' => 255, 'categoryLabel' => 30] as $key => $max) {
            if (array_key_exists($key, $input)) {
                $data[$key] = self::text($input[$key], $key, 0, $max, $errors);
            }
        }
        if (($data['city'] ?? null) === '') {
            $data['city'] = 'Cairo';
        }
        foreach (['venueNote', 'doorsInfo', 'categoryLabel'] as $key) {
            if (($data[$key] ?? null) === '') {
                $data[$key] = null;
            }
        }
        if (array_key_exists('description', $input)) {
            $text = self::text($input['description'], 'description', 0, 5000, $errors, true);
            $data['description'] = $text === '' ? self::NO_DESCRIPTION : $text;
        }
        if (array_key_exists('image', $input)) {
            $data['image'] = self::image($input['image'], $errors);
        }
        if (array_key_exists('program', $input)) {
            $data['program'] = self::program($input['program'], $errors);
        }
        $data['tiers'] = self::tiers($input['tiers'] ?? null, $errors);

        if ($errors !== []) {
            throw new HttpException(422, 'Please check the event details.', $errors);
        }
        return $data;
    }

    /** @param array<mixed> $input */
    public static function status(array $input): string
    {
        $status = $input['status'] ?? null;
        if (!in_array($status, self::STATUSES, true)) {
            throw new HttpException(422, 'Please check the event details.', ['status' => 'Choose on-sale, sold-out or draft.']);
        }
        return $status;
    }

    /** The fingerprint the admin was given with the event. @param array<mixed> $input */
    public static function version(array $input): string
    {
        $version = $input['version'] ?? null;
        if (!is_string($version) || !preg_match('/^[0-9a-f]{64}$/D', $version)) {
            throw new HttpException(422, 'Reload the event and try again.', ['version' => 'The event version is missing.']);
        }
        return $version;
    }

    private static function text(mixed $value, string $field, int $min, int $max, array &$errors, bool $lines = false): string
    {
        $banned = $lines ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            $errors[$field] = 'Enter text.';
            return '';
        }
        $value = trim($lines ? str_replace(["\r\n", "\r"], "\n", $value) : $value);
        if (preg_match($banned, $value)) {
            $errors[$field] = 'Remove line breaks and control characters.';
        } elseif (mb_strlen($value) < $min) {
            $errors[$field] = $min > 1 ? "Enter at least {$min} characters." : 'This field is required.';
        } elseif (mb_strlen($value) > $max) {
            $errors[$field] = "Use at most {$max} characters.";
        }
        return $value;
    }

    /** Empty, an https address, a file under assets/, or one of the sample photo ids. */
    private static function image(mixed $value, array &$errors): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $safe = is_string($value) && strlen($value) <= 500 && !preg_match('/[\s"\'<>\\\\`]/', $value) && (
            preg_match('/^photo-[0-9a-f]+-[0-9a-f]+$/D', $value)
            || (preg_match('#^assets/[A-Za-z0-9_./-]+\.(png|jpe?g|webp|gif|svg)$#D', $value) && !str_contains($value, '..'))
            || (str_starts_with($value, 'https://') && filter_var($value, FILTER_VALIDATE_URL) !== false)
        );
        if (!$safe) {
            $errors['image'] = 'Use an https:// address or a file under assets/.';
            return null;
        }
        return $value;
    }

    private static function program(mixed $value, array &$errors): array
    {
        if (!is_array($value) || !array_is_list($value) || count($value) > self::MAX_PROGRAM) {
            $errors['program'] = 'The schedule may have up to ' . self::MAX_PROGRAM . ' rows.';
            return [];
        }
        $rows = [];
        foreach ($value as $i => $row) {
            $row = is_array($row) ? $row : [];
            $rows[] = [
                'time' => self::text($row['time'] ?? null, "program.{$i}.time", 1, 20, $errors),
                'title' => self::text($row['title'] ?? null, "program.{$i}.title", 1, 150, $errors),
            ];
        }
        return $rows;
    }

    private static function tiers(mixed $value, array &$errors): array
    {
        if (!is_array($value) || !array_is_list($value) || $value === [] || count($value) > self::MAX_TIERS) {
            $errors['tiers'] = 'Add between 1 and ' . self::MAX_TIERS . ' ticket categories.';
            return [];
        }
        $tiers = [];
        $names = [];
        $ids = [];
        foreach ($value as $i => $tier) {
            $tier = is_array($tier) ? $tier : [];
            $id = $tier['id'] ?? null;
            if ($id !== null && (!is_string($id) || !self::isSlug($id) || isset($ids[$id]))) {
                $errors["tiers.{$i}.id"] = 'This ticket category is not valid.';
                $id = null;
            }
            $name = self::text($tier['name'] ?? null, "tiers.{$i}.name", 1, 80, $errors);
            if (isset($names[mb_strtolower($name)])) {
                $errors["tiers.{$i}.name"] = 'Each ticket category needs its own name.';
            }
            // whole JSON numbers only: "650" and 650.5 are refused
            $price = $tier['price'] ?? null;
            if (!is_int($price) || $price < 1 || $price > self::MAX_PRICE) {
                $errors["tiers.{$i}.price"] = 'Enter a whole price from 1 to ' . self::MAX_PRICE . ' EGP.';
            }
            $remaining = $tier['remaining'] ?? null;
            if (!is_int($remaining) || $remaining < 0 || $remaining > self::MAX_STOCK) {
                $errors["tiers.{$i}.remaining"] = 'Enter tickets available from 0 to ' . self::MAX_STOCK . '.';
            }
            $note = self::text($tier['note'] ?? '', "tiers.{$i}.note", 0, 150, $errors);

            $names[mb_strtolower($name)] = true;
            if ($id !== null) {
                $ids[$id] = true;
            }
            $tiers[] = ['id' => $id, 'name' => $name, 'price' => $price, 'remaining' => $remaining, 'note' => $note];
        }
        return $tiers;
    }

    public static function isSlug(string $slug): bool
    {
        return strlen($slug) <= 80 && preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/D', $slug) === 1;
    }
}
