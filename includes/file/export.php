<?php
declare(strict_types=1);

/** Dependency-free report export helpers for File Management reports. */

/** Prevent spreadsheet formulas from being interpreted when a report is opened. */
function fm_cell_text($value): string {
    $s = trim((string)$value);
    if ($s !== '' && in_array($s[0], ['=', '+', '-', '@'], true)) $s = "'" . $s;
    return $s;
}

function fm_export_xls(string $filename, string $title, array $headers, array $rows, string $subtitle = ''): void {
    $filename = preg_replace('/[^A-Za-z0-9_\-]+/', '_', $filename) ?: 'report';
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.xls"');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    $esc = static fn($v): string => htmlspecialchars(fm_cell_text($v), ENT_QUOTES, 'UTF-8');
    echo '<!doctype html><html><head><meta charset="utf-8">';
    echo '<style>table{border-collapse:collapse;font-family:Arial;font-size:11px}'
        . 'td,th{border:1px solid #999;padding:4px 7px;vertical-align:top}'
        . 'th{background:#0b1f3a;color:#fff;font-weight:bold}'
        . '.ttl{font-size:16px;font-weight:bold;color:#0b1f3a}'
        . '.sub{font-size:11px;color:#555}</style></head><body>';
    echo '<table><tr><td class="ttl" colspan="' . max(1, count($headers)) . '">' . $esc($title) . '</td></tr>';
    if ($subtitle !== '') echo '<tr><td class="sub" colspan="' . max(1, count($headers)) . '">' . $esc($subtitle) . '</td></tr>';
    echo '<tr>';
    foreach ($headers as $h) echo '<th>' . $esc($h) . '</th>';
    echo '</tr>';
    foreach ($rows as $row) {
        echo '<tr>';
        foreach ($headers as $key => $_) echo '<td>' . $esc($row[$key] ?? '') . '</td>';
        echo '</tr>';
    }
    echo '</table></body></html>';
    exit;
}

function fm_pdf_escape(string $s): string {
    if (function_exists('iconv')) {
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);
        if ($converted !== false) $s = $converted;
    }
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s) ?? '';
    return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $s);
}

/** Build a simple paginated PDF containing the report rows as aligned text. */
function fm_export_pdf(string $filename, string $title, array $headers, array $rows, string $subtitle = ''): void {
    $filename = preg_replace('/[^A-Za-z0-9_\-]+/', '_', $filename) ?: 'report';
    $lines = [];
    $lines[] = strtoupper($title);
    if ($subtitle !== '') $lines[] = $subtitle;
    $lines[] = 'Generated: ' . date('Y-m-d H:i:s') . ' | UPF File Management System';
    $lines[] = str_repeat('=', 110);
    foreach ($headers as $h) $lines[] = strtoupper((string)$h);
    $lines[] = str_repeat('-', 110);
    foreach ($rows as $row) {
        $parts = [];
        foreach ($headers as $key => $label) {
            $v = (string)($row[$key] ?? '');
            $parts[] = $label . ': ' . ($v === '' ? '-' : $v);
        }
        $line = implode('   |   ', $parts);
        foreach (explode("\n", wordwrap($line, 104, "\n", true)) as $wrapped) $lines[] = $wrapped;
    }
    $lines[] = str_repeat('=', 110);
    $lines[] = 'End of report - ' . count($rows) . ' row(s).';

    // 66 lines per A4 page at 12pt leading.
    $pages = array_chunk($lines, 64);
    if (!$pages) $pages = [[]];

    $objects = [];
    $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
    $kids = [];
    $nextId = 4;
    foreach ($pages as $pageLines) {
        $pageId = $nextId++;
        $contentId = $nextId++;
        $kids[] = $pageId . ' 0 R';
        $stream = "BT\n/F1 9 Tf\n12 TL\n40 805 Td\n";
        foreach ($pageLines as $line) $stream .= '(' . fm_pdf_escape($line) . ") Tj\nT*\n";
        $stream .= "ET\n";
        $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] '
            . '/Resources << /Font << /F1 3 0 R >> >> /Contents ' . $contentId . ' 0 R >>';
        $objects[$contentId] = '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . 'endstream';
    }
    $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
    ksort($objects);
    $max = max(array_keys($objects));

    $pdf = "%PDF-1.4\n";
    $offsets = [];
    for ($i = 1; $i <= $max; $i++) {
        if (!isset($objects[$i])) { $objects[$i] = '<< >>'; }
        $offsets[$i] = strlen($pdf);
        $pdf .= $i . " 0 obj\n" . $objects[$i] . "\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 " . ($max + 1) . "\n0000000000 65535 f \n";
    for ($i = 1; $i <= $max; $i++) $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    $pdf .= "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo $pdf;
    exit;
}
