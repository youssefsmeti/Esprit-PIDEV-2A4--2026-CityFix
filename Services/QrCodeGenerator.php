<?php
/**
 * Services/QrCodeGenerator.php
 * Générateur QR Code ISO/IEC 18004 en PHP pur (mode Octet/UTF-8, correction M, versions 1 à 12).
 * Aucune extension graphique (GD/Imagick) requise : produit une matrice booléenne
 * exploitable directement en SVG (HTML) et en vecteurs natifs dans le PDF.
 */

declare(strict_types=1);

class QrCodeGenerator
{
    /**
     * Capacité en octets (mode Byte, correction M) et paramètres RS par version (1..12) :
     * [totalCodewords, ecCodewordsPerBlock, group1Blocks, group1Data, group2Blocks, group2Data]
     */
    private const VERSION_TABLE = [
        1  => [26,  10, 1, 16, 0,  0],
        2  => [44,  16, 1, 28, 0,  0],
        3  => [70,  26, 1, 44, 0,  0],
        4  => [100, 18, 2, 32, 0,  0],
        5  => [134, 24, 2, 43, 0,  0],
        6  => [172, 16, 4, 27, 0,  0],
        7  => [196, 18, 4, 31, 0,  0],
        8  => [242, 22, 2, 38, 2, 39],
        9  => [292, 22, 3, 36, 2, 37],
        10 => [346, 26, 4, 43, 1, 44],
        11 => [404, 30, 1, 50, 4, 51],
        12 => [466, 22, 6, 36, 2, 37],
    ];

    /** Coordonnées des motifs d'alignement par version (ISO 18004 Tableau E.1). */
    private const ALIGNMENT_POSITIONS = [
        1  => [],
        2  => [6, 18],
        3  => [6, 22],
        4  => [6, 26],
        5  => [6, 30],
        6  => [6, 34],
        7  => [6, 22, 38],
        8  => [6, 24, 42],
        9  => [6, 26, 46],
        10 => [6, 28, 50],
        11 => [6, 30, 54],
        12 => [6, 32, 58],
    ];

    /** Chaînes de format BCH(15,5) pré-masquées (correction M = 00, masques 0..7). */
    private const FORMAT_INFO_M = [
        0 => 0x5412,
        1 => 0x5125,
        2 => 0x5E7C,
        3 => 0x5B4B,
        4 => 0x45F9,
        5 => 0x40CE,
        6 => 0x4F97,
        7 => 0x4AA0,
    ];

    /** Chaînes d'information de version BCH(18,6) pour versions 7..12. */
    private const VERSION_INFO = [
        7  => 0x07C94,
        8  => 0x085BC,
        9  => 0x09A99,
        10 => 0x0A4D3,
        11 => 0x0BBF6,
        12 => 0x0C762,
    ];

    /**
     * Génère la matrice carrée du QR Code (true = module foncé, false = module clair).
     * @return array<int, array<int, bool>>
     */
    public static function generateMatrix(string $payload): array
    {
        $bytes = array_values(unpack('C*', $payload) ?: []);
        $len = count($bytes);

        $version = self::chooseVersion($len);
        $size = 17 + 4 * $version;
        $codewords = self::encodeCodewords($bytes, $version);
        $bits = self::interleaveToBits($codewords, $version);

        $matrix = array_fill(0, $size, array_fill(0, $size, false));
        $reserved = array_fill(0, $size, array_fill(0, $size, false));

        self::placeFunctionPatterns($matrix, $reserved, $version, $size);
        self::placeDataBits($matrix, $reserved, $bits, $size);

        $bestMask = 0;
        $bestScore = PHP_INT_MAX;
        $bestMatrix = $matrix;

        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = self::applyMask($matrix, $reserved, $mask, $size);
            self::placeFormatInfo($candidate, $mask, $size);
            if ($version >= 7) {
                self::placeVersionInfo($candidate, $version, $size);
            }
            $score = self::evaluatePenalty($candidate, $size);
            if ($score < $bestScore) {
                $bestScore = $score;
                $bestMask = $mask;
                $bestMatrix = $candidate;
            }
        }

        return $bestMatrix;
    }

    /** Rendu SVG autonome avec zone calme (quiet zone) conforme. */
    public static function toSvg(string $payload, int $moduleSize = 4, int $quietZone = 4): string
    {
        $matrix = self::generateMatrix($payload);
        $count = count($matrix);
        $total = ($count + 2 * $quietZone) * $moduleSize;
        $rects = '';

        for ($y = 0; $y < $count; $y++) {
            for ($x = 0; $x < $count; $x++) {
                if ($matrix[$y][$x]) {
                    $px = ($x + $quietZone) * $moduleSize;
                    $py = ($y + $quietZone) * $moduleSize;
                    $rects .= '<rect x="' . $px . '" y="' . $py . '" width="' . $moduleSize . '" height="' . $moduleSize . '"/>';
                }
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $total . ' ' . $total
            . '" width="' . $total . '" height="' . $total . '" shape-rendering="crispEdges" role="img" aria-label="QR Code de vérification">'
            . '<rect width="100%" height="100%" fill="#FFFFFF"/>'
            . '<g fill="#102A43">' . $rects . '</g>'
            . '</svg>';
    }

    private static function chooseVersion(int $byteLength): int
    {
        foreach (self::VERSION_TABLE as $version => $spec) {
            $dataCodewords = $spec[2] * $spec[3] + $spec[4] * $spec[5];
            $charCountBits = $version >= 10 ? 16 : 8;
            $availableBytes = (int) floor(($dataCodewords * 8 - 4 - $charCountBits) / 8);
            if ($byteLength <= $availableBytes) {
                return $version;
            }
        }
        throw new InvalidArgumentException('URL trop longue pour le générateur QR Code.');
    }

    /** @param int[] $bytes @return int[] */
    private static function encodeCodewords(array $bytes, int $version): array
    {
        $spec = self::VERSION_TABLE[$version];
        $totalDataCodewords = $spec[2] * $spec[3] + $spec[4] * $spec[5];
        $bitStream = [];

        // Mode Byte = 0100
        self::pushBits($bitStream, 0b0100, 4);
        // Nombre d'octets (8 bits pour v1..9, 16 bits pour v10..12)
        self::pushBits($bitStream, count($bytes), $version >= 10 ? 16 : 8);
        foreach ($bytes as $b) {
            self::pushBits($bitStream, $b, 8);
        }

        $maxBits = $totalDataCodewords * 8;
        $terminator = min(4, $maxBits - count($bitStream));
        for ($i = 0; $i < $terminator; $i++) {
            $bitStream[] = 0;
        }
        while (count($bitStream) % 8 !== 0) {
            $bitStream[] = 0;
        }

        $codewords = [];
        for ($i = 0; $i < count($bitStream); $i += 8) {
            $val = 0;
            for ($j = 0; $j < 8; $j++) {
                $val = ($val << 1) | $bitStream[$i + $j];
            }
            $codewords[] = $val;
        }

        $padBytes = [0xEC, 0x11];
        $padIdx = 0;
        while (count($codewords) < $totalDataCodewords) {
            $codewords[] = $padBytes[$padIdx % 2];
            $padIdx++;
        }
        return $codewords;
    }

    /** @param int[] $dataCodewords @return int[] */
    private static function interleaveToBits(array $dataCodewords, int $version): array
    {
        [$totalCodewords, $ecPerBlock, $g1Blocks, $g1Data, $g2Blocks, $g2Data] = self::VERSION_TABLE[$version];

        $blocks = [];
        $ecBlocks = [];
        $offset = 0;
        for ($b = 0; $b < $g1Blocks; $b++) {
            $slice = array_slice($dataCodewords, $offset, $g1Data);
            $offset += $g1Data;
            $blocks[] = $slice;
            $ecBlocks[] = self::reedSolomon($slice, $ecPerBlock);
        }
        for ($b = 0; $b < $g2Blocks; $b++) {
            $slice = array_slice($dataCodewords, $offset, $g2Data);
            $offset += $g2Data;
            $blocks[] = $slice;
            $ecBlocks[] = self::reedSolomon($slice, $ecPerBlock);
        }

        $finalBytes = [];
        $maxDataLen = max($g1Data, $g2Data);
        for ($i = 0; $i < $maxDataLen; $i++) {
            foreach ($blocks as $blk) {
                if (isset($blk[$i])) {
                    $finalBytes[] = $blk[$i];
                }
            }
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            foreach ($ecBlocks as $ec) {
                if (isset($ec[$i])) {
                    $finalBytes[] = $ec[$i];
                }
            }
        }

        $bits = [];
        foreach ($finalBytes as $byte) {
            self::pushBits($bits, $byte, 8);
        }
        $remainder = [0, 0, 7, 7, 7, 7, 7, 0, 0, 0, 0, 0, 0][$version] ?? 0;
        for ($i = 0; $i < $remainder; $i++) {
            $bits[] = 0;
        }
        return $bits;
    }

    /** @param int[] $data @return int[] */
    private static function reedSolomon(array $data, int $ecCount): array
    {
        [$exp, $log] = self::gfTables();
        $gen = [1];
        for ($i = 0; $i < $ecCount; $i++) {
            $gen = self::polyMul($gen, [1, $exp[$i]], $exp, $log);
        }

        $msg = array_merge($data, array_fill(0, $ecCount, 0));
        $dataLen = count($data);
        for ($i = 0; $i < $dataLen; $i++) {
            $coef = $msg[$i];
            if ($coef !== 0) {
                $logCoef = $log[$coef];
                for ($j = 0; $j < count($gen); $j++) {
                    if ($gen[$j] !== 0) {
                        $msg[$i + $j] ^= $exp[($log[$gen[$j]] + $logCoef) % 255];
                    }
                }
            }
        }
        return array_slice($msg, $dataLen);
    }

    /** @return array{0: int[], 1: int[]} */
    private static function gfTables(): array
    {
        static $tables = null;
        if ($tables !== null) {
            return $tables;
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
        $tables = [$exp, $log];
        return $tables;
    }

    /** @param int[] $a @param int[] $b @return int[] */
    private static function polyMul(array $a, array $b, array $exp, array $log): array
    {
        $res = array_fill(0, count($a) + count($b) - 1, 0);
        foreach ($a as $i => $va) {
            if ($va === 0) {
                continue;
            }
            foreach ($b as $j => $vb) {
                if ($vb !== 0) {
                    $res[$i + $j] ^= $exp[($log[$va] + $log[$vb]) % 255];
                }
            }
        }
        return $res;
    }

    private static function placeFunctionPatterns(array &$matrix, array &$reserved, int $version, int $size): void
    {
        // 3 motifs de repérage (haut-gauche, haut-droite, bas-gauche) + séparateurs
        self::placeFinder($matrix, $reserved, 0, 0, $size);
        self::placeFinder($matrix, $reserved, $size - 7, 0, $size);
        self::placeFinder($matrix, $reserved, 0, $size - 7, $size);

        // Motifs d'alignement
        $pos = self::ALIGNMENT_POSITIONS[$version];
        $cnt = count($pos);
        for ($i = 0; $i < $cnt; $i++) {
            for ($j = 0; $j < $cnt; $j++) {
                $cx = $pos[$i];
                $cy = $pos[$j];
                if ($reserved[$cy][$cx]) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $dark = max(abs($dx), abs($dy)) !== 1;
                        $matrix[$cy + $dy][$cx + $dx] = $dark;
                        $reserved[$cy + $dy][$cx + $dx] = true;
                    }
                }
            }
        }

        // Motifs de synchronisation (timing)
        for ($i = 8; $i < $size - 8; $i++) {
            $dark = ($i % 2) === 0;
            if (!$reserved[6][$i]) {
                $matrix[6][$i] = $dark;
                $reserved[6][$i] = true;
            }
            if (!$reserved[$i][6]) {
                $matrix[$i][6] = $dark;
                $reserved[$i][6] = true;
            }
        }

        // Module sombre fixe
        $matrix[$size - 8][8] = true;
        $reserved[$size - 8][8] = true;

        // Réserver zones de format (15 bits)
        for ($i = 0; $i < 9; $i++) {
            if ($i !== 6) {
                $reserved[8][$i] = true;
                $reserved[$i][8] = true;
            }
        }
        for ($i = $size - 8; $i < $size; $i++) {
            $reserved[8][$i] = true;
            $reserved[$i][8] = true;
        }

        // Réserver zones de version (versions >= 7)
        if ($version >= 7) {
            for ($i = 0; $i < 6; $i++) {
                for ($j = 0; $j < 3; $j++) {
                    $reserved[$i][$size - 11 + $j] = true;
                    $reserved[$size - 11 + $j][$i] = true;
                }
            }
        }
    }

    private static function placeFinder(array &$matrix, array &$reserved, int $ox, int $oy, int $size): void
    {
        for ($dy = -1; $dy <= 7; $dy++) {
            for ($dx = -1; $dx <= 7; $dx++) {
                $x = $ox + $dx;
                $y = $oy + $dy;
                if ($x < 0 || $y < 0 || $x >= $size || $y >= $size) {
                    continue;
                }
                $inBox = $dx >= 0 && $dx <= 6 && $dy >= 0 && $dy <= 6;
                $dark = $inBox && (
                    $dx === 0 || $dx === 6 || $dy === 0 || $dy === 6
                    || ($dx >= 2 && $dx <= 4 && $dy >= 2 && $dy <= 4)
                );
                $matrix[$y][$x] = $dark;
                $reserved[$y][$x] = true;
            }
        }
    }

    /** @param int[] $bits */
    private static function placeDataBits(array &$matrix, array $reserved, array $bits, int $size): void
    {
        $bitIdx = 0;
        $totalBits = count($bits);
        $up = true;

        for ($col = $size - 1; $col > 0; $col -= 2) {
            if ($col === 6) {
                $col--;
            }
            for ($step = 0; $step < $size; $step++) {
                $y = $up ? ($size - 1 - $step) : $step;
                for ($c = 0; $c < 2; $c++) {
                    $x = $col - $c;
                    if (!$reserved[$y][$x]) {
                        $matrix[$y][$x] = $bitIdx < $totalBits && $bits[$bitIdx] === 1;
                        $bitIdx++;
                    }
                }
            }
            $up = !$up;
        }
    }

    private static function applyMask(array $matrix, array $reserved, int $mask, int $size): array
    {
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($reserved[$y][$x]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => (($y + $x) % 2) === 0,
                    1 => ($y % 2) === 0,
                    2 => ($x % 3) === 0,
                    3 => (($y + $x) % 3) === 0,
                    4 => (((int) floor($y / 2) + (int) floor($x / 3)) % 2) === 0,
                    5 => (($y * $x) % 2 + ($y * $x) % 3) === 0,
                    6 => (((($y * $x) % 2) + (($y * $x) % 3)) % 2) === 0,
                    7 => (((($y + $x) % 2) + (($y * $x) % 3)) % 2) === 0,
                };
                if ($invert) {
                    $matrix[$y][$x] = !$matrix[$y][$x];
                }
            }
        }
        return $matrix;
    }

    private static function placeFormatInfo(array &$matrix, int $mask, int $size): void
    {
        $bits = self::FORMAT_INFO_M[$mask];
        for ($i = 0; $i <= 5; $i++) {
            $matrix[8][$i] = (($bits >> (14 - $i)) & 1) === 1;
        }
        $matrix[8][7] = (($bits >> 8) & 1) === 1;
        $matrix[8][8] = (($bits >> 7) & 1) === 1;
        $matrix[7][8] = (($bits >> 6) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) {
            $matrix[5 - $i][8] = (($bits >> (5 - $i)) & 1) === 1;
        }

        for ($i = 0; $i < 8; $i++) {
            $matrix[8][$size - 1 - $i] = (($bits >> $i) & 1) === 1;
        }
        for ($i = 0; $i < 7; $i++) {
            $matrix[$size - 1 - $i][8] = (($bits >> (14 - $i)) & 1) === 1;
        }
    }

    private static function placeVersionInfo(array &$matrix, int $version, int $size): void
    {
        $bits = self::VERSION_INFO[$version];
        for ($i = 0; $i < 18; $i++) {
            $dark = (($bits >> $i) & 1) === 1;
            $r = (int) floor($i / 3);
            $c = $size - 11 + ($i % 3);
            $matrix[$r][$c] = $dark;
            $matrix[$c][$r] = $dark;
        }
    }

    private static function evaluatePenalty(array $matrix, int $size): int
    {
        $penalty = 0;

        // Règle 1 : 5 modules identiques consécutifs ou plus en ligne/colonne
        for ($y = 0; $y < $size; $y++) {
            $runRow = 1;
            $runCol = 1;
            for ($x = 1; $x < $size; $x++) {
                if ($matrix[$y][$x] === $matrix[$y][$x - 1]) {
                    $runRow++;
                } else {
                    if ($runRow >= 5) {
                        $penalty += 3 + ($runRow - 5);
                    }
                    $runRow = 1;
                }
                if ($matrix[$x][$y] === $matrix[$x - 1][$y]) {
                    $runCol++;
                } else {
                    if ($runCol >= 5) {
                        $penalty += 3 + ($runCol - 5);
                    }
                    $runCol = 1;
                }
            }
            if ($runRow >= 5) {
                $penalty += 3 + ($runRow - 5);
            }
            if ($runCol >= 5) {
                $penalty += 3 + ($runCol - 5);
            }
        }

        // Règle 2 : blocs 2x2 de même couleur
        for ($y = 0; $y < $size - 1; $y++) {
            for ($x = 0; $x < $size - 1; $x++) {
                $c = $matrix[$y][$x];
                if ($matrix[$y][$x + 1] === $c && $matrix[$y + 1][$x] === $c && $matrix[$y + 1][$x + 1] === $c) {
                    $penalty += 3;
                }
            }
        }

        // Règle 3 : motifs 1011101 entourés de 4 modules clairs
        $pattern1 = [true, false, true, true, true, false, true, false, false, false, false];
        $pattern2 = [false, false, false, false, true, false, true, true, true, false, true];
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x <= $size - 11; $x++) {
                $m1 = true;
                $m2 = true;
                $m3 = true;
                $m4 = true;
                for ($k = 0; $k < 11; $k++) {
                    if ($matrix[$y][$x + $k] !== $pattern1[$k]) {
                        $m1 = false;
                    }
                    if ($matrix[$y][$x + $k] !== $pattern2[$k]) {
                        $m2 = false;
                    }
                    if ($matrix[$x + $k][$y] !== $pattern1[$k]) {
                        $m3 = false;
                    }
                    if ($matrix[$x + $k][$y] !== $pattern2[$k]) {
                        $m4 = false;
                    }
                }
                if ($m1 || $m2) {
                    $penalty += 40;
                }
                if ($m3 || $m4) {
                    $penalty += 40;
                }
            }
        }

        // Règle 4 : proportion de modules sombres proche de 50 %
        $dark = 0;
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($matrix[$y][$x]) {
                    $dark++;
                }
            }
        }
        $percent = ($dark * 100) / ($size * $size);
        $prev5 = (int) floor(abs($percent - 50) / 5);
        $penalty += $prev5 * 10;

        return $penalty;
    }

    /** @param int[] $stream */
    private static function pushBits(array &$stream, int $value, int $count): void
    {
        for ($i = $count - 1; $i >= 0; $i--) {
            $stream[] = ($value >> $i) & 1;
        }
    }
}
