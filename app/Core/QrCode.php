<?php
declare(strict_types=1);

namespace XP\Core;

/**
 * A small QR Code generator for ticket tokens (ISO/IEC 18004), so no library is
 * needed. It makes one kind of symbol only: version 3 (29 x 29 squares), error
 * correction level M, byte mode, mask 0. That holds up to 42 bytes.
 */
final class QrCode
{
    private const SIZE = 29;
    private const DATA_BYTES = 44;
    private const CHECK_BYTES = 26;
    private const FORMAT = 0x5412;      // the 15 format bits that mean "level M, mask 0"

    /** The symbol as an SVG picture, with the white border scanners need. */
    public static function svg(string $text): string
    {
        $path = '';
        foreach (self::modules($text) as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    $path .= "M{$x} {$y}h1v1h-1z";
                }
            }
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="-4 -4 37 37" width="296" height="296" shape-rendering="crispEdges">'
            . '<rect x="-4" y="-4" width="37" height="37" fill="#fff"/><path fill="#000" d="' . $path . '"/></svg>';
    }

    /** @return list<list<bool>> rows of squares, true = dark */
    public static function modules(string $text): array
    {
        if (strlen($text) > self::DATA_BYTES - 2) {
            throw new \InvalidArgumentException('Too long for this QR code.');
        }
        $grid = self::fixedPatterns();             // null = still free for data
        $data = self::dataBytes($text);
        $bits = '';
        foreach (array_merge($data, self::checkBytes($data, self::CHECK_BYTES)) as $byte) {
            $bits .= sprintf('%08b', $byte);
        }

        // two columns at a time, from the right, alternately upwards and downwards
        $next = 0;
        for ($right = self::SIZE - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;                        // skip the timing column
            }
            $upwards = (($right + 1) & 2) === 0;
            for ($step = 0; $step < self::SIZE; $step++) {
                $y = $upwards ? self::SIZE - 1 - $step : $step;
                foreach ([$right, $right - 1] as $x) {
                    if ($grid[$y][$x] === null) {
                        $dark = ($bits[$next] ?? '0') === '1';
                        $next++;
                        $grid[$y][$x] = (($x + $y) % 2 === 0) ? !$dark : $dark;      // mask 0
                    }
                }
            }
        }
        return $grid;
    }

    /**
     * Reed-Solomon error correction bytes over GF(256).
     *
     * @param list<int> $data
     * @return list<int>
     */
    public static function checkBytes(array $data, int $count): array
    {
        $generator = array_fill(0, $count, 0);
        $generator[$count - 1] = 1;
        for ($i = 0, $root = 1; $i < $count; $i++, $root = self::multiply($root, 2)) {
            for ($j = 0; $j < $count; $j++) {
                $generator[$j] = self::multiply($generator[$j], $root) ^ ($generator[$j + 1] ?? 0);
            }
        }
        $remainder = array_fill(0, $count, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($remainder);
            $remainder[] = 0;
            foreach ($generator as $i => $coefficient) {
                $remainder[$i] ^= self::multiply($coefficient, $factor);
            }
        }
        return $remainder;
    }

    private static function multiply(int $a, int $b): int
    {
        $product = 0;
        for ($i = 7; $i >= 0; $i--) {
            $product = (($product << 1) ^ (($product >> 7) * 0x11D)) ^ ((($b >> $i) & 1) * $a);
        }
        return $product;
    }

    /** Mode "bytes", the length, the text, then padding. @return list<int> */
    private static function dataBytes(string $text): array
    {
        $bits = '0100' . sprintf('%08b', strlen($text));
        foreach (str_split($text) as $character) {
            $bits .= sprintf('%08b', ord($character));
        }
        $bits .= '0000';                                     // end marker; now a whole number of bytes
        $bytes = array_map('bindec', str_split($bits, 8));
        for ($pad = 0xEC; count($bytes) < self::DATA_BYTES; $pad ^= 0xEC ^ 0x11) {
            $bytes[] = $pad;
        }
        return $bytes;
    }

    /** The parts every symbol has: corner squares, timing lines, alignment square and format bits. */
    private static function fixedPatterns(): array
    {
        $grid = array_fill(0, self::SIZE, array_fill(0, self::SIZE, null));
        for ($i = 0; $i < self::SIZE; $i++) {
            $grid[6][$i] = $grid[$i][6] = $i % 2 === 0;
        }
        // three finder squares with their white margin, then the alignment square
        foreach ([[3, 3, 4], [25, 3, 4], [3, 25, 4], [22, 22, 2]] as [$centreX, $centreY, $radius]) {
            for ($dy = -$radius; $dy <= $radius; $dy++) {
                for ($dx = -$radius; $dx <= $radius; $dx++) {
                    $x = $centreX + $dx;
                    $y = $centreY + $dy;
                    if ($x >= 0 && $x < self::SIZE && $y >= 0 && $y < self::SIZE) {
                        $ring = max(abs($dx), abs($dy));
                        $grid[$y][$x] = $radius === 4 ? ($ring !== 2 && $ring !== 4) : $ring !== 1;
                    }
                }
            }
        }
        // the format bits are written twice, so a damaged corner does not lose them
        for ($i = 0; $i < 15; $i++) {
            $dark = (bool) ((self::FORMAT >> $i) & 1);
            [$x, $y] = match (true) {
                $i < 6 => [8, $i],
                $i < 8 => [8, $i + 1],
                $i === 8 => [7, 8],
                default => [14 - $i, 8],
            };
            $grid[$y][$x] = $dark;
            [$x, $y] = $i < 8 ? [self::SIZE - 1 - $i, 8] : [8, self::SIZE - 15 + $i];
            $grid[$y][$x] = $dark;
        }
        $grid[self::SIZE - 8][8] = true;                     // one module that is always dark
        return $grid;
    }
}
