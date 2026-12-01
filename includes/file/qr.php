<?php
declare(strict_types=1);

/**
 * Minimal, dependency-free QR encoder (byte mode, EC level M, versions 1–7).
 * The payload is only a short internal token, so these capacities are ample:
 * v1=14, v2=26, v3=42, v4=62, v5=84, v6=106, v7=122 bytes.
 *
 * Produces SVG rather than a raster image so no GD/Imagick extension is
 * required. The token never contains personnel information.
 */

function fm_qr_params(int $version): ?array {
    $t = [
        1 => [26, 10, 1], 2 => [44, 16, 1], 3 => [70, 26, 1],
        4 => [100, 18, 2], 5 => [134, 24, 2], 6 => [172, 16, 4],
        7 => [196, 18, 4],
    ];
    if (!isset($t[$version])) return null;
    [$total, $ecPerBlock, $blocks] = $t[$version];
    return [
        'total'       => $total,
        'ec_per'      => $ecPerBlock,
        'blocks'      => $blocks,
        'data'        => $total - $ecPerBlock * $blocks,
        'size'        => 17 + 4 * $version,
    ];
}

function fm_qr_version_for(int $byteLength): int {
    // Byte mode, EC M: usable payload = data codewords - 2 header bytes.
    $capacities = [1 => 14, 2 => 26, 3 => 42, 4 => 62, 5 => 84, 6 => 106, 7 => 122];
    foreach ($capacities as $v => $cap) {
        if ($byteLength <= $cap) return $v;
    }
    return 0;
}

/** Galois field multiplication for GF(2^8), primitive polynomial 0x11d. */
function fm_gf_mul(int $a, int $b): int {
    $p = 0;
    for ($i = 7; $i >= 0; --$i) {
        $p = (($p << 1) ^ (($p & 0x80) ? 0x11d : 0)) & 0xff;
        if (($b >> $i) & 1) $p ^= $a;
    }
    return $p;
}

/** @return int[] Reed–Solomon ECC codewords */
function fm_qr_ecc(array $data, int $count): array {
    // Generator polynomial ∏(x − α^i) for i = 0 … count-1.
    $gen = [1];
    $root = 1;
    for ($i = 0; $i < $count; ++$i) {
        $next = array_fill(0, count($gen) + 1, 0);
        foreach ($gen as $j => $c) {
            $next[$j] ^= $c;
            $next[$j + 1] ^= fm_gf_mul($c, $root);
        }
        $gen = $next;
        $root = fm_gf_mul($root, 2);
    }
    $res = array_fill(0, $count, 0);
    foreach ($data as $byte) {
        $factor = $byte ^ $res[0];
        array_shift($res);
        $res[] = 0;
        foreach ($gen as $j => $c) {
            // The generator has degree count+1; the LFSR has only `count`
            // registers, so coefficients 1..count feed res[0..count-1].
            if ($j > 0) $res[$j - 1] ^= fm_gf_mul($c, $factor);
        }
    }
    return $res;
}

/** @return int[] interleaved codeword stream */
function fm_qr_codewords(string $payload, array $p): array {
    $bits = [];
    $put = function(int $value, int $length) use (&$bits): void {
        for ($i = $length - 1; $i >= 0; --$i) $bits[] = ($value >> $i) & 1;
    };
    $put(4, 4);                                  // byte mode
    $put(strlen($payload), 8);                   // character count (v1–7)
    foreach (unpack('C*', $payload) ?: [] as $byte) $put($byte, 8);

    $capacityBits = $p['data'] * 8;
    $put(0, min(4, $capacityBits - count($bits)));
    while (count($bits) % 8 !== 0) $bits[] = 0;
    $data = [];
    for ($i = 0; $i < count($bits); $i += 8) {
        $byte = 0;
        for ($j = 0; $j < 8; ++$j) $byte = ($byte << 1) | $bits[$i + $j];
        $data[] = $byte;
    }
    for ($i = count($data), $pad = 0xec; $i < $p['data']; ++$i, $pad = ($pad === 0xec ? 0x11 : 0xec)) {
        $data[] = $pad;
    }

    // Split into blocks (all versions in range use equal-sized blocks).
    $perBlock = intdiv($p['data'], $p['blocks']);
    $blocks = [];
    for ($b = 0; $b < $p['blocks']; ++$b) {
        $chunk = array_slice($data, $b * $perBlock, $perBlock);
        $blocks[] = ['data' => $chunk, 'ecc' => fm_qr_ecc($chunk, $p['ec_per'])];
    }
    $out = [];
    for ($i = 0; $i < $perBlock; ++$i) {
        foreach ($blocks as $b) $out[] = $b['data'][$i];
    }
    for ($i = 0; $i < $p['ec_per']; ++$i) {
        foreach ($blocks as $b) $out[] = $b['ecc'][$i];
    }
    return $out;
}

function fm_format_bits(int $mask): int {
    $data = $mask;                       // EC level M = 0b00
    $rem = $data << 10;
    for ($i = 15; $i >= 10; --$i) {
        if (($rem >> ($i - 1)) & 1) $rem ^= 0x537 << ($i - 10);
    }
    return (($data << 10) | $rem) ^ 0x5412;
}

/**
 * @return array{matrix: array<int,array<int,bool>>, size:int}
 */
function fm_qr_matrix(string $payload): ?array {
    $version = fm_qr_version_for(strlen($payload));
    if (!$version) return null;
    $p = fm_qr_params($version);
    $size = $p['size'];
    $m = [];
    $fixed = [];
    for ($y = 0; $y < $size; ++$y) {
        for ($x = 0; $x < $size; ++$x) { $m[$y][$x] = false; $fixed[$y][$x] = false; }
    }
    $set = function(int $x, int $y, bool $on) use (&$m, &$fixed): void {
        if ($x < 0 || $y < 0 || $x >= count($m) || $y >= count($m)) return;
        $m[$y][$x] = $on;
        $fixed[$y][$x] = true;
    };

    // Three finder patterns plus their separators.
    foreach ([[0, 0], [$size - 7, 0], [0, $size - 7]] as [$ox, $oy]) {
        for ($dy = -1; $dy <= 7; ++$dy) {
            for ($dx = -1; $dx <= 7; ++$dx) {
                $x = $ox + $dx; $y = $oy + $dy;
                if ($x < 0 || $y < 0 || $x >= $size || $y >= $size) continue;
                $inner = ($dx >= 0 && $dx <= 6 && $dy >= 0 && $dy <= 6);
                $on = $inner && (
                    $dx === 0 || $dx === 6 || $dy === 0 || $dy === 6 ||
                    ($dx >= 2 && $dx <= 4 && $dy >= 2 && $dy <= 4)
                );
                $set($x, $y, $on);
            }
        }
    }
    // Timing patterns.
    for ($i = 8; $i < $size - 8; ++$i) {
        $set($i, 6, $i % 2 === 0);
        $set(6, $i, $i % 2 === 0);
    }
    // Alignment pattern (single, bottom-right, for versions >= 2).
    if ($version >= 2) {
        $cx = $size - 7; $cy = $size - 7;
        for ($dy = -2; $dy <= 2; ++$dy) {
            for ($dx = -2; $dx <= 2; ++$dx) {
                $on = max(abs($dx), abs($dy)) !== 1;
                $set($cx + $dx, $cy + $dy, $on);
            }
        }
    }
    // Format information area (mask 0) and the permanent dark module.
    $fmt = fm_format_bits(0);
    for ($i = 0; $i <= 5; ++$i) $set(8, $i, (bool)(($fmt >> $i) & 1));
    $set(8, 7, (bool)(($fmt >> 6) & 1));
    $set(8, 8, (bool)(($fmt >> 7) & 1));
    $set(7, 8, (bool)(($fmt >> 8) & 1));
    for ($i = 9; $i <= 14; ++$i) $set(14 - $i, 8, (bool)(($fmt >> $i) & 1));
    for ($i = 0; $i <= 7; ++$i) $set($size - 1 - $i, 8, (bool)(($fmt >> $i) & 1));
    for ($i = 8; $i <= 14; ++$i) $set(8, $size - 15 + $i, (bool)(($fmt >> $i) & 1));
    $set(8, $size - 8, true);

    // Interleaved data bits, zig-zag from the bottom right.
    $words = fm_qr_codewords($payload, $p);
    $stream = '';
    foreach ($words as $word) $stream .= str_pad(decbin($word), 8, '0', STR_PAD_LEFT);
    $idx = 0; $up = true;
    for ($right = $size - 1; $right >= 1; $right -= 2) {
        if ($right === 6) $right = 5;
        for ($vert = 0; $vert < $size; ++$vert) {
            $y = $up ? $size - 1 - $vert : $vert;
            for ($k = 0; $k < 2; ++$k) {
                $x = $right - $k;
                if ($fixed[$y][$x]) continue;
                if ($idx < strlen($stream)) {
                    $m[$y][$x] = $stream[$idx] === '1';
                    ++$idx;
                }
            }
        }
        $up = !$up;
    }
    // Mask 0: invert where (x + y) is even, excluding function modules.
    for ($y = 0; $y < $size; ++$y) {
        for ($x = 0; $x < $size; ++$x) {
            if (!$fixed[$y][$x] && (($x + $y) % 2 === 0)) $m[$y][$x] = !$m[$y][$x];
        }
    }
    return ['matrix' => $m, 'size' => $size];
}

/** Render an inline SVG QR code. */
function fm_qr_svg(string $payload, int $scale = 5): string {
    $qr = fm_qr_matrix($payload);
    if (!$qr) return '';
    $m = $qr['matrix']; $size = $qr['size'];
    $quiet = 4;
    $dimension = ($size + $quiet * 2) * $scale;
    $parts = ['<svg xmlns="http://www.w3.org/2000/svg" width="' . $dimension . '" height="' . $dimension
        . '" viewBox="0 0 ' . $dimension . ' ' . $dimension . '" shape-rendering="crispEdges" role="img" aria-label="File QR code">'];
    $parts[] = '<rect width="' . $dimension . '" height="' . $dimension . '" fill="#fff"/>';
    for ($y = 0; $y < $size; ++$y) {
        for ($x = 0; $x < $size; ++$x) {
            if (!empty($m[$y][$x])) {
                $parts[] = '<rect x="' . (($x + $quiet) * $scale) . '" y="' . (($y + $quiet) * $scale)
                    . '" width="' . $scale . '" height="' . $scale . '" fill="#0b1f3a"/>';
            }
        }
    }
    $parts[] = '</svg>';
    return implode('', $parts);
}
