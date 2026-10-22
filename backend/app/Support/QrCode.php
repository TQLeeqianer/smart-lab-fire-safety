<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * A small QR code encoder (byte mode, error correction level M, versions 1 to 10, so up to 213 bytes) that draws the
 * code as SVG. Enough for a link printed on a poster, without adding a package. Follows ISO/IEC 18004, laid out the way
 * Project Nayuki's reference encoder does it.
 */
final class QrCode
{
    /** Error correction codewords per block, level M, by version. */
    private const ECC_PER_BLOCK = [1 => 10, 16, 26, 18, 24, 16, 18, 22, 22, 26];

    /** Number of error correction blocks, level M, by version. */
    private const BLOCKS = [1 => 1, 1, 1, 2, 2, 4, 4, 4, 5, 5];

    /** @var list<list<bool>> */
    private array $modules = [];

    /** @var list<list<bool>> */
    private array $reserved = [];

    private int $size;

    private function __construct(private readonly int $version)
    {
        $this->size = $version * 4 + 17;
        $this->modules = array_fill(0, $this->size, array_fill(0, $this->size, false));
        $this->reserved = $this->modules;
    }

    /** The code as an SVG image: dark squares on a white background with the usual quiet zone around it. */
    public static function svg(string $text, int $border = 4): string
    {
        $matrix = self::matrix($text);
        $size = count($matrix) + $border * 2;
        $path = '';
        foreach ($matrix as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    $path .= 'M'.($x + $border).','.($y + $border).'h1v1h-1z';
                }
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$size.' '.$size.'" shape-rendering="crispEdges" role="img" aria-label="QR code">'
            .'<rect width="100%" height="100%" fill="#fff"/><path d="'.$path.'" fill="#000"/></svg>';
    }

    /** @return list<list<bool>> rows of modules, true for dark */
    public static function matrix(string $text): array
    {
        $length = strlen($text);
        $version = null;
        foreach (array_keys(self::BLOCKS) as $candidate) {
            if (4 + ($candidate < 10 ? 8 : 16) + $length * 8 <= self::dataCodewords($candidate) * 8) {
                $version = $candidate;
                break;
            }
        }
        if ($version === null) {
            throw new InvalidArgumentException('Text is too long for a version 10 QR code.');
        }

        $qr = new self($version);
        $qr->drawFunctionPatterns();
        $qr->drawCodewords($qr->addEccAndInterleave(self::dataBytes($text, $version)));
        $best = null;
        $bestPenalty = PHP_INT_MAX;
        foreach (range(0, 7) as $mask) {
            $qr->applyMask($mask);
            $qr->drawFormatBits($mask);
            $penalty = $qr->penalty();
            if ($penalty < $bestPenalty) {
                [$best, $bestPenalty] = [$mask, $penalty];
            }
            $qr->applyMask($mask);
        }
        $qr->applyMask($best);
        $qr->drawFormatBits($best);

        return $qr->modules;
    }

    private static function rawDataModules(int $version): int
    {
        $result = (16 * $version + 128) * $version + 64;
        if ($version >= 2) {
            $align = intdiv($version, 7) + 2;
            $result -= (25 * $align - 10) * $align - 55;
            if ($version >= 7) {
                $result -= 36;
            }
        }

        return $result;
    }

    private static function dataCodewords(int $version): int
    {
        return intdiv(self::rawDataModules($version), 8) - self::ECC_PER_BLOCK[$version] * self::BLOCKS[$version];
    }

    /** @return list<int> */
    private static function dataBytes(string $text, int $version): array
    {
        $bits = '0100'.str_pad(decbin(strlen($text)), $version < 10 ? 8 : 16, '0', STR_PAD_LEFT);
        foreach (str_split($text) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }
        $capacity = self::dataCodewords($version) * 8;
        $bits .= str_repeat('0', min(4, $capacity - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
        $bytes = array_map('bindec', str_split($bits, 8));
        for ($pad = 0xEC; count($bytes) < $capacity / 8; $pad ^= 0xEC ^ 0x11) {
            $bytes[] = $pad;
        }

        return $bytes;
    }

    private function set(int $x, int $y, bool $dark): void
    {
        $this->modules[$y][$x] = $dark;
        $this->reserved[$y][$x] = true;
    }

    private function drawFunctionPatterns(): void
    {
        for ($i = 0; $i < $this->size; $i++) {
            $this->set(6, $i, $i % 2 === 0);
            $this->set($i, 6, $i % 2 === 0);
        }
        foreach ([[3, 3], [$this->size - 4, 3], [3, $this->size - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $x = $cx + $dx;
                    $y = $cy + $dy;
                    if ($x >= 0 && $x < $this->size && $y >= 0 && $y < $this->size) {
                        $distance = max(abs($dx), abs($dy));
                        $this->set($x, $y, $distance !== 2 && $distance !== 4);
                    }
                }
            }
        }
        $positions = $this->alignmentPositions();
        $last = count($positions) - 1;
        foreach ($positions as $i => $px) {
            foreach ($positions as $j => $py) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $last) || ($i === $last && $j === 0)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->set($px + $dx, $py + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
        $this->drawFormatBits(0);
        if ($this->version >= 7) {
            $remainder = $this->version;
            for ($i = 0; $i < 12; $i++) {
                $remainder = ($remainder << 1) ^ (($remainder >> 11) * 0x1F25);
            }
            $bits = $this->version << 12 | $remainder;
            for ($i = 0; $i < 18; $i++) {
                $dark = (($bits >> $i) & 1) === 1;
                $a = $this->size - 11 + $i % 3;
                $b = intdiv($i, 3);
                $this->set($a, $b, $dark);
                $this->set($b, $a, $dark);
            }
        }
    }

    /** @return list<int> */
    private function alignmentPositions(): array
    {
        if ($this->version === 1) {
            return [];
        }
        $count = intdiv($this->version, 7) + 2;
        $step = (int) ceil(($this->version * 4 + 4) / ($count * 2 - 2)) * 2;
        $positions = [];
        for ($i = 0, $position = $this->size - 7; $i < $count - 1; $i++, $position -= $step) {
            array_unshift($positions, $position);
        }
        array_unshift($positions, 6);

        return $positions;
    }

    private function drawFormatBits(int $mask): void
    {
        $data = 0 << 3 | $mask; // level M is 00
        $remainder = $data;
        for ($i = 0; $i < 10; $i++) {
            $remainder = ($remainder << 1) ^ (($remainder >> 9) * 0x537);
        }
        $bits = ($data << 10 | $remainder) ^ 0x5412;
        $bit = fn (int $i): bool => (($bits >> $i) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) {
            $this->set(8, $i, $bit($i));
        }
        $this->set(8, 7, $bit(6));
        $this->set(8, 8, $bit(7));
        $this->set(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $this->set(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $this->set($this->size - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->set(8, $this->size - 15 + $i, $bit($i));
        }
        $this->set(8, $this->size - 8, true);
    }

    /**
     * @param  list<int>  $data
     * @return list<int>
     */
    private function addEccAndInterleave(array $data): array
    {
        $blocks = self::BLOCKS[$this->version];
        $eccLength = self::ECC_PER_BLOCK[$this->version];
        $raw = intdiv(self::rawDataModules($this->version), 8);
        $shortBlocks = $blocks - $raw % $blocks;
        $shortLength = intdiv($raw, $blocks);
        $divisor = self::divisor($eccLength);
        $all = [];
        for ($i = 0, $k = 0; $i < $blocks; $i++) {
            $length = $shortLength - $eccLength + ($i < $shortBlocks ? 0 : 1);
            $block = array_slice($data, $k, $length);
            $k += $length;
            $ecc = self::remainder($block, $divisor);
            if ($i < $shortBlocks) {
                $block[] = 0;
            }
            $all[] = array_merge($block, $ecc);
        }
        $result = [];
        for ($i = 0; $i < count($all[0]); $i++) {
            foreach ($all as $j => $block) {
                if ($i !== $shortLength - $eccLength || $j >= $shortBlocks) {
                    $result[] = $block[$i];
                }
            }
        }

        return $result;
    }

    /** @return list<int> */
    private static function divisor(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::multiply($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::multiply($root, 0x02);
        }

        return $result;
    }

    /**
     * @param  list<int>  $data
     * @param  list<int>  $divisor
     * @return list<int>
     */
    private static function remainder(array $data, array $divisor): array
    {
        $result = array_fill(0, count($divisor), 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($result);
            $result[] = 0;
            foreach ($divisor as $i => $coefficient) {
                $result[$i] ^= self::multiply($coefficient, $factor);
            }
        }

        return $result;
    }

    private static function multiply(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }

        return $z;
    }

    /** @param  list<int>  $data */
    private function drawCodewords(array $data): void
    {
        $i = 0;
        $total = count($data) * 8;
        for ($right = $this->size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vertical = 0; $vertical < $this->size; $vertical++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y = $upward ? $this->size - 1 - $vertical : $vertical;
                    if (! $this->reserved[$y][$x] && $i < $total) {
                        $this->modules[$y][$x] = (($data[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function applyMask(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                $invert = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => $x * $y % 2 + $x * $y % 3 === 0,
                    6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0,
                    default => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
                };
                if ($invert && ! $this->reserved[$y][$x]) {
                    $this->modules[$y][$x] = ! $this->modules[$y][$x];
                }
            }
        }
    }

    /** Runs of one colour, 2x2 blocks and an unbalanced dark/light ratio make a code harder to scan. */
    private function penalty(): int
    {
        $penalty = 0;
        $dark = 0;
        for ($a = 0; $a < $this->size; $a++) {
            foreach ([true, false] as $rows) {
                $run = 1;
                for ($b = 1; $b < $this->size; $b++) {
                    $current = $rows ? $this->modules[$a][$b] : $this->modules[$b][$a];
                    $previous = $rows ? $this->modules[$a][$b - 1] : $this->modules[$b - 1][$a];
                    if ($current === $previous) {
                        $run++;
                        $penalty += $run === 5 ? 3 : ($run > 5 ? 1 : 0);
                    } else {
                        $run = 1;
                    }
                }
            }
        }
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                $dark += $this->modules[$y][$x] ? 1 : 0;
                if ($x < $this->size - 1 && $y < $this->size - 1) {
                    $colour = $this->modules[$y][$x];
                    if ($colour === $this->modules[$y][$x + 1] && $colour === $this->modules[$y + 1][$x] && $colour === $this->modules[$y + 1][$x + 1]) {
                        $penalty += 3;
                    }
                }
            }
        }
        $total = $this->size * $this->size;

        return $penalty + intdiv(abs($dark * 20 - $total * 10) + $total - 1, $total) * 10 - 10;
    }
}
