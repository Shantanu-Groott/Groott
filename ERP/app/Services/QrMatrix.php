<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Pure-PHP ISO/IEC 18004 QR Code Matrix Encoder (Byte Mode, ECC Level L, Versions 1-6).
 * Zero external extensions required; outputs a square boolean grid [row][col] (true = dark module).
 */
final class QrMatrix
{
    /** @var array<int, array{dataBytes:int, totalCodewords:int, blocks:int, ecPerBlock:int, align:int[]}> */
    private const VERSIONS = [
        1 => ['dataBytes' => 17,  'totalCodewords' => 26,  'blocks' => 1, 'ecPerBlock' => 7,  'align' => []],
        2 => ['dataBytes' => 32,  'totalCodewords' => 44,  'blocks' => 1, 'ecPerBlock' => 10, 'align' => [6, 18]],
        3 => ['dataBytes' => 53,  'totalCodewords' => 70,  'blocks' => 1, 'ecPerBlock' => 15, 'align' => [6, 22]],
        4 => ['dataBytes' => 78,  'totalCodewords' => 100, 'blocks' => 1, 'ecPerBlock' => 20, 'align' => [6, 26]],
        5 => ['dataBytes' => 106, 'totalCodewords' => 134, 'blocks' => 1, 'ecPerBlock' => 26, 'align' => [6, 30]],
        6 => ['dataBytes' => 134, 'totalCodewords' => 172, 'blocks' => 2, 'ecPerBlock' => 18, 'align' => [6, 34]],
    ];

    // Pre-computed BCH(15,5) format bits for ECC Level L (01) + Mask 0..7 XOR 0x5412
    private const FORMAT_L = [
        0 => 0x77C4,
        1 => 0x72F3,
        2 => 0x7DAA,
        3 => 0x789D,
        4 => 0x662F,
        5 => 0x6318,
        6 => 0x6C41,
        7 => 0x6976,
    ];

    /**
     * Encode text into a QR matrix (`bool[][]`).
     * @return bool[][]
     */
    public static function encode(string $text): array
    {
        $len = strlen($text);
        if ($len > 134) {
            $text = substr($text, 0, 134);
            $len = 134;
        }

        $ver = 6;
        foreach (self::VERSIONS as $v => $spec) {
            if ($len <= $spec['dataBytes']) {
                $ver = $v;
                break;
            }
        }
        $spec = self::VERSIONS[$ver];
        $totalDataCw = $spec['totalCodewords'] - ($spec['blocks'] * $spec['ecPerBlock']);

        // Build Byte-mode bit stream: mode 0100 (4b) + charCount (8b) + payload + terminator + pad bytes
        $bits = '0100' . str_pad(decbin($len), 8, '0', STR_PAD_LEFT);
        for ($i = 0; $i < $len; $i++) {
            $bits .= str_pad(decbin(ord($text[$i])), 8, '0', STR_PAD_LEFT);
        }

        $maxBits = $totalDataCw * 8;
        $termLen = min(4, $maxBits - strlen($bits));
        $bits .= str_repeat('0', max(0, $termLen));
        if (strlen($bits) % 8 !== 0) {
            $bits .= str_repeat('0', 8 - (strlen($bits) % 8));
        }

        $padBytes = ['11101100', '00010001']; // 0xEC, 0x11
        $pIdx = 0;
        while (strlen($bits) < $maxBits) {
            $bits .= $padBytes[$pIdx % 2];
            $pIdx++;
        }

        $dataCodewords = [];
        for ($i = 0; $i < strlen($bits); $i += 8) {
            $dataCodewords[] = (int)bindec(substr($bits, $i, 8));
        }

        // Reed-Solomon error correction per block + interleaving
        $blocks = $spec['blocks'];
        $blockLen = intdiv(count($dataCodewords), $blocks);
        $dataBlocks = [];
        $ecBlocks = [];
        for ($b = 0; $b < $blocks; $b++) {
            $chunk = array_slice($dataCodewords, $b * $blockLen, $blockLen);
            $dataBlocks[] = $chunk;
            $ecBlocks[] = self::rsCompute($chunk, $spec['ecPerBlock']);
        }

        $finalStream = [];
        for ($i = 0; $i < $blockLen; $i++) {
            for ($b = 0; $b < $blocks; $b++) {
                $finalStream[] = $dataBlocks[$b][$i];
            }
        }
        for ($i = 0; $i < $spec['ecPerBlock']; $i++) {
            for ($b = 0; $b < $blocks; $b++) {
                $finalStream[] = $ecBlocks[$b][$i];
            }
        }

        $streamBits = '';
        foreach ($finalStream as $cw) {
            $streamBits .= str_pad(decbin($cw), 8, '0', STR_PAD_LEFT);
        }

        // Build base matrix with function patterns
        $size = 4 * $ver + 17;
        $grid = array_fill(0, $size, array_fill(0, $size, false));
        $reserved = array_fill(0, $size, array_fill(0, $size, false));

        self::placeFinder($grid, $reserved, 0, 0);
        self::placeFinder($grid, $reserved, 0, $size - 7);
        self::placeFinder($grid, $reserved, $size - 7, 0);
        self::placeSeparators($grid, $reserved, $size);
        self::placeTiming($grid, $reserved, $size);

        foreach ($spec['align'] as $r) {
            foreach ($spec['align'] as $c) {
                if (!$reserved[$r][$c]) {
                    self::placeAlignment($grid, $reserved, $r, $c);
                }
            }
        }

        // Dark module & reserve format info areas
        $grid[$size - 8][8] = true;
        $reserved[$size - 8][8] = true;
        self::reserveFormatAreas($reserved, $size);

        // Place data bits in standard zig-zag order
        self::placeDataBits($grid, $reserved, $size, $streamBits);

        // Select best mask (0..7) by minimal penalty score
        $bestGrid = $grid;
        $bestScore = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = self::applyMask($grid, $reserved, $size, $mask);
            self::writeFormatBits($candidate, $size, self::FORMAT_L[$mask]);
            $score = self::penaltyScore($candidate, $size);
            if ($score < $bestScore) {
                $bestScore = $score;
                $bestGrid = $candidate;
            }
        }

        return $bestGrid;
    }

    /**
     * Render inline clean SVG string with a quiet zone for UI display.
     */
    public static function toSvg(string $text, int $pxSize = 110): string
    {
        $matrix = self::encode($text);
        $n = count($matrix);
        $quiet = 2;
        $total = $n + ($quiet * 2);

        $paths = '';
        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                if ($matrix[$r][$c]) {
                    $x = $c + $quiet;
                    $y = $r + $quiet;
                    $paths .= "M{$x},{$y}h1v1h-1z";
                }
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $pxSize . '" height="' . $pxSize . '" viewBox="0 0 ' . $total . ' ' . $total . '" shape-rendering="crispEdges">'
            . '<rect width="' . $total . '" height="' . $total . '" fill="#ffffff"/>'
            . '<path d="' . $paths . '" fill="#183324"/>'
            . '</svg>';
    }

    private static function placeFinder(array &$grid, array &$res, int $top, int $left): void
    {
        for ($r = 0; $r < 7; $r++) {
            for ($c = 0; $c < 7; $c++) {
                $dark = ($r === 0 || $r === 6 || $c === 0 || $c === 6 || ($r >= 2 && $r <= 4 && $c >= 2 && $c <= 4));
                $grid[$top + $r][$left + $c] = $dark;
                $res[$top + $r][$left + $c] = true;
            }
        }
    }

    private static function placeSeparators(array &$grid, array &$res, int $size): void
    {
        for ($i = 0; $i < 8; $i++) {
            // Top-left
            $res[7][$i] = true; $grid[7][$i] = false;
            $res[$i][7] = true; $grid[$i][7] = false;
            // Top-right
            $res[7][$size - 1 - $i] = true; $grid[7][$size - 1 - $i] = false;
            $res[$i][$size - 8] = true;     $grid[$i][$size - 8] = false;
            // Bottom-left
            $res[$size - 8][$i] = true;     $grid[$size - 8][$i] = false;
            $res[$size - 1 - $i][7] = true; $grid[$size - 1 - $i][7] = false;
        }
    }

    private static function placeTiming(array &$grid, array &$res, int $size): void
    {
        for ($i = 8; $i < $size - 8; $i++) {
            $dark = ($i % 2 === 0);
            if (!$res[6][$i]) {
                $grid[6][$i] = $dark;
                $res[6][$i] = true;
            }
            if (!$res[$i][6]) {
                $grid[$i][6] = $dark;
                $res[$i][6] = true;
            }
        }
    }

    private static function placeAlignment(array &$grid, array &$res, int $centerR, int $centerC): void
    {
        for ($dr = -2; $dr <= 2; $dr++) {
            for ($dc = -2; $dc <= 2; $dc++) {
                $r = $centerR + $dr;
                $c = $centerC + $dc;
                $grid[$r][$c] = (max(abs($dr), abs($dc)) === 2 || ($dr === 0 && $dc === 0));
                $res[$r][$c] = true;
            }
        }
    }

    private static function reserveFormatAreas(array &$res, int $size): void
    {
        for ($i = 0; $i <= 8; $i++) {
            $res[8][$i] = true;
            $res[$i][8] = true;
        }
        for ($i = 0; $i < 8; $i++) {
            $res[8][$size - 1 - $i] = true;
        }
        for ($i = 0; $i < 7; $i++) {
            $res[$size - 1 - $i][8] = true;
        }
    }

    private static function writeFormatBits(array &$grid, int $size, int $format): void
    {
        for ($i = 0; $i < 15; $i++) {
            $bit = (($format >> $i) & 1) === 1;
            // First copy around top-left finder
            if ($i < 6) {
                $grid[8][$i] = $bit;
            } elseif ($i === 6) {
                $grid[8][7] = $bit;
            } elseif ($i === 7) {
                $grid[8][8] = $bit;
            } elseif ($i === 8) {
                $grid[7][8] = $bit;
            } else {
                $grid[14 - $i][8] = $bit;
            }
            // Second copy (bottom-left & top-right)
            if ($i < 8) {
                $grid[$size - 1 - $i][8] = $bit;
            } else {
                $grid[8][$size - 15 + $i] = $bit;
            }
        }
    }

    private static function placeDataBits(array &$grid, array $res, int $size, string $bits): void
    {
        $bitLen = strlen($bits);
        $bitIdx = 0;
        $up = true;

        for ($col = $size - 1; $col > 0; $col -= 2) {
            if ($col === 6) {
                $col--; // Skip vertical timing column
            }
            for ($step = 0; $step < $size; $step++) {
                $row = $up ? ($size - 1 - $step) : $step;
                for ($d = 0; $d < 2; $d++) {
                    $c = $col - $d;
                    if ($res[$row][$c]) {
                        continue;
                    }
                    $grid[$row][$c] = ($bitIdx < $bitLen) ? ($bits[$bitIdx] === '1') : false;
                    $bitIdx++;
                }
            }
            $up = !$up;
        }
    }

    private static function applyMask(array $grid, array $res, int $size, int $mask): array
    {
        $out = $grid;
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                if ($res[$r][$c]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => (($r + $c) % 2) === 0,
                    1 => ($r % 2) === 0,
                    2 => ($c % 3) === 0,
                    3 => (($r + $c) % 3) === 0,
                    4 => ((intdiv($r, 2) + intdiv($c, 3)) % 2) === 0,
                    5 => ((($r * $c) % 2) + (($r * $c) % 3)) === 0,
                    6 => (((($r * $c) % 2) + (($r * $c) % 3)) % 2) === 0,
                    7 => (((($r + $c) % 2) + (($r * $c) % 3)) % 2) === 0,
                    default => false,
                };
                if ($invert) {
                    $out[$r][$c] = !$out[$r][$c];
                }
            }
        }
        return $out;
    }

    private static function penaltyScore(array $grid, int $size): int
    {
        $score = 0;
        // Rule 1: horizontal & vertical runs >= 5
        for ($r = 0; $r < $size; $r++) {
            $runH = 1;
            $runV = 1;
            for ($c = 1; $c < $size; $c++) {
                if ($grid[$r][$c] === $grid[$r][$c - 1]) {
                    $runH++;
                } else {
                    if ($runH >= 5) $score += 3 + ($runH - 5);
                    $runH = 1;
                }
                if ($grid[$c][$r] === $grid[$c - 1][$r]) {
                    $runV++;
                } else {
                    if ($runV >= 5) $score += 3 + ($runV - 5);
                    $runV = 1;
                }
            }
            if ($runH >= 5) $score += 3 + ($runH - 5);
            if ($runV >= 5) $score += 3 + ($runV - 5);
        }
        // Rule 2: 2x2 blocks
        for ($r = 0; $r < $size - 1; $r++) {
            for ($c = 0; $c < $size - 1; $c++) {
                $v = $grid[$r][$c];
                if ($v === $grid[$r][$c + 1] && $v === $grid[$r + 1][$c] && $v === $grid[$r + 1][$c + 1]) {
                    $score += 3;
                }
            }
        }
        return $score;
    }

    /** @return int[] */
    private static function rsCompute(array $data, int $ecCount): array
    {
        [$exp, $log] = self::gfTables();
        $gen = [1];
        for ($i = 0; $i < $ecCount; $i++) {
            $gen = self::gfPolyMul($gen, [1, $exp[$i]], $exp, $log);
        }

        $res = array_merge($data, array_fill(0, $ecCount, 0));
        $dataLen = count($data);
        for ($i = 0; $i < $dataLen; $i++) {
            $factor = $res[$i];
            if ($factor !== 0) {
                for ($j = 0; $j < count($gen); $j++) {
                    $res[$i + $j] ^= self::gfMul($gen[$j], $factor, $exp, $log);
                }
            }
        }
        return array_slice($res, $dataLen);
    }

    private static function gfTables(): array
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }
        $exp = array_fill(0, 512, 0);
        $log = array_fill(0, 256, 0);
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            $exp[$i] = $x;
            $log[$x] = $i;
            $x <<= 1;
            if ($x >= 256) {
                $x ^= 0x11D;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            $exp[$i] = $exp[$i - 255];
        }
        return $cached = [$exp, $log];
    }

    private static function gfMul(int $a, int $b, array $exp, array $log): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }
        return $exp[$log[$a] + $log[$b]];
    }

    private static function gfPolyMul(array $p, array $q, array $exp, array $log): array
    {
        $out = array_fill(0, count($p) + count($q) - 1, 0);
        foreach ($p as $i => $pv) {
            foreach ($q as $j => $qv) {
                $out[$i + $j] ^= self::gfMul($pv, $qv, $exp, $log);
            }
        }
        return $out;
    }
}
