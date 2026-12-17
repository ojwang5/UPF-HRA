<?php
declare(strict_types=1);

/**
 * Bulk upload helpers for course records.
 *
 * Supports UTF-8 CSV and .xlsx workbooks. XLSX is read/written with a small
 * built-in ZIP/XML implementation so the module also works on XAMPP installs
 * where PHP's zip extension is not enabled. Legacy .xls files must be saved as
 * .xlsx or CSV first.
 */

const TRAINING_UPLOAD_COLUMNS = [
    'code' => 'Record code (optional)',
    'course' => 'Course name',
    'nature' => 'Course type',
    'school' => 'Training school',
    'place' => 'Place (optional)',
    'intake' => 'Intake',
    'directorate' => 'Directorate',
    'units' => 'Units (separate with ;)',
    'start_date' => 'Start date (YYYY-MM-DD)',
    'end_date' => 'End date (YYYY-MM-DD)',
    'status' => 'Status',
    'sponsor' => 'Sponsor (optional)',
    'notes' => 'Notes (optional)',
    'commandant' => 'Commandant at intake',
    'chief_instructor' => 'Chief Instructor at intake',
    'course_coordinator' => 'Course Coordinator at intake',
    'admin' => 'Admin at intake',
    'school_accountant' => 'School Accountant at intake',
    'trainers' => 'Trainers at intake (one per line or ;)',
    'other_management' => 'Other management at intake',
];

function training_upload_headers(): array {
    return array_keys(TRAINING_UPLOAD_COLUMNS);
}

function training_upload_sample(): array {
    return [
        '', 'Junior Staff Course', 'Professional', 'Police Training School Kabalye',
        'Kabalye', '2026 Intake 1', 'Human Resource Development', 'ICT;Finance',
        '2026-01-12', '2026-03-06', 'pending', 'UPF', '',
        'SSP John Doe', 'ASP Jane Doe', 'SGT Moses Ali', '', 'SGT Peter Okello',
        'CPL Anne Nanyonjo', '',
    ];
}

function training_template_csv(): string {
    $out = fopen('php://temp', 'w+');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, training_upload_headers());
    fputcsv($out, training_upload_sample());
    rewind($out);
    $csv = stream_get_contents($out);
    fclose($out);
    return (string)$csv;
}

/* ── Minimal ZIP reader/writer ─────────────────────────────────────────── */

function training_zip_read(string $bytes): array {
    $eocd = strrpos($bytes, "PK\x05\x06");
    if ($eocd === false || $eocd + 22 > strlen($bytes)) {
        throw new RuntimeException('The workbook is not a valid .xlsx file.');
    }
    $count = unpack('v', substr($bytes, $eocd + 10, 2))[1];
    $pos = unpack('V', substr($bytes, $eocd + 16, 4))[1];
    $files = [];
    for ($i = 0; $i < $count; $i++) {
        if (substr($bytes, $pos, 4) !== "PK\x01\x02") {
            throw new RuntimeException('The workbook index is damaged.');
        }
        $method = unpack('v', substr($bytes, $pos + 10, 2))[1];
        $csize  = unpack('V', substr($bytes, $pos + 20, 4))[1];
        $nameLen = unpack('v', substr($bytes, $pos + 28, 2))[1];
        $extraLen = unpack('v', substr($bytes, $pos + 30, 2))[1];
        $commentLen = unpack('v', substr($bytes, $pos + 32, 2))[1];
        $local = unpack('V', substr($bytes, $pos + 42, 4))[1];
        $name = substr($bytes, $pos + 46, $nameLen);
        if (substr($bytes, $local, 4) !== "PK\x03\x04") {
            throw new RuntimeException('The workbook contains an invalid entry.');
        }
        $lName = unpack('v', substr($bytes, $local + 26, 2))[1];
        $lExtra = unpack('v', substr($bytes, $local + 28, 2))[1];
        $data = substr($bytes, $local + 30 + $lName + $lExtra, $csize);
        if ($method === 8) {
            $data = @gzinflate($data);
            if ($data === false) throw new RuntimeException('Could not decompress the workbook.');
        } elseif ($method !== 0) {
            throw new RuntimeException('Unsupported workbook compression.');
        }
        $files[$name] = $data;
        $pos += 46 + $nameLen + $extraLen + $commentLen;
    }
    return $files;
}

function training_zip_write(array $files): string {
    $time = ((int)date('H') << 11) | ((int)date('i') << 5) | ((int)date('s') >> 1);
    $year = max(1980, (int)date('Y'));
    $date = (($year - 1980) << 9) | ((int)date('n') << 5) | (int)date('j');
    $local = '';
    $central = '';
    $offset = 0;
    foreach ($files as $name => $data) {
        $len = strlen($data);
        $crc = crc32($data);
        $local .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, $time, $date, $crc, $len, $len, strlen($name), 0)
            . $name . $data;
        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, $time, $date,
            $crc, $len, $len, strlen($name), 0, 0, 0, 0, 0, $offset);
        $central .= $name;
        $offset += 30 + strlen($name) + $len;
    }
    $count = count($files);
    $centralSize = strlen($central);
    $end = pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, $centralSize, $offset, 0);
    return $local . $central . $end;
}

/* ── XLSX parsing ──────────────────────────────────────────────────────── */

function training_xml(string $xml): ?SimpleXMLElement {
    $prev = libxml_use_internal_errors(true);
    $doc = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    return $doc === false ? null : $doc;
}

function training_xlsx_column(string $ref): int {
    $letters = strtoupper(preg_replace('/[^A-Z]/', '', $ref) ?: 'A');
    $n = 0;
    foreach (str_split($letters) as $ch) $n = $n * 26 + (ord($ch) - 64);
    return max(0, $n - 1);
}

/** Excel serial date -> Y-m-d (handles the 1900 leap-year quirk). */
function training_xlsx_date(string $serial): string {
    $n = (float)$serial;
    if ($n < 1 || $n > 2958465) return $serial;
    $days = (int)floor($n) - ($n < 60 ? 1 : 0);
    $ts = gmmktime(12, 0, 0, 1, 1, 1899) + $days * 86400;
    return gmdate('Y-m-d', $ts);
}

function training_xlsx_rows(array $files): array {
    $shared = [];
    if (isset($files['xl/sharedStrings.xml']) && ($xml = training_xml($files['xl/sharedStrings.xml']))) {
        foreach ($xml->xpath('//*[local-name()="si"]') ?: [] as $si) {
            $text = '';
            foreach ($si->xpath('.//*[local-name()="t"]') ?: [] as $t) $text .= (string)$t;
            $shared[] = $text;
        }
    }
    $sheet = null;
    foreach (array_keys($files) as $name) {
        if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $name)) { $sheet = $files[$name]; break; }
    }
    if ($sheet === null || !($xml = training_xml($sheet))) {
        throw new RuntimeException('No readable worksheet was found in the workbook.');
    }

    $rows = [];
    foreach ($xml->xpath('//*[local-name()="row"]') ?: [] as $rowNode) {
        $cells = [];
        foreach ($rowNode->xpath('./*[local-name()="c"]') ?: [] as $cell) {
            $col = training_xlsx_column((string)($cell['r'] ?? 'A'));
            $type = (string)($cell['t'] ?? '');
            $vals = $cell->xpath('./*[local-name()="v"]') ?: [];
            $raw = $vals ? (string)$vals[0] : '';
            if ($type === 'inlineStr') {
                $text = '';
                foreach ($cell->xpath('.//*[local-name()="t"]') ?: [] as $t) $text .= (string)$t;
            } elseif ($type === 's') {
                $text = $shared[(int)$raw] ?? '';
            } elseif ($type === 'b') {
                $text = $raw === '1' ? 'TRUE' : 'FALSE';
            } else {
                $text = $raw;
            }
            $cells[$col] = $text;
        }
        if (!$cells) continue;
        $max = max(array_keys($cells));
        $row = [];
        for ($i = 0; $i <= $max; $i++) $row[] = $cells[$i] ?? '';
        $rows[] = $row;
    }
    return $rows;
}

/** Read a CSV or XLSX upload into a header row plus data rows. */
function training_read_table(string $tmp, string $originalName): array {
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if ($ext === 'csv' || $ext === 'txt') {
        $fh = fopen($tmp, 'rb');
        if (!$fh) throw new RuntimeException('Could not open the uploaded file.');
        $rows = [];
        while (($row = fgetcsv($fh)) !== false) $rows[] = $row;
        fclose($fh);
        if (!$rows) throw new RuntimeException('The file is empty.');
        if (isset($rows[0][0])) $rows[0][0] = preg_replace('/^\xEF\xBB\xBF/', '', $rows[0][0]);
        return $rows;
    }
    if ($ext === 'xlsx') {
        $bytes = file_get_contents($tmp);
        if ($bytes === false) throw new RuntimeException('Could not read the uploaded workbook.');
        return training_xlsx_rows(training_zip_read($bytes));
    }
    if ($ext === 'xls') {
        throw new RuntimeException('Old .xls workbooks are not supported. Save the file as .xlsx or CSV and upload it again.');
    }
    throw new RuntimeException('Upload a .csv or .xlsx file.');
}

/** Map header names to column indexes, ignoring case and punctuation. */
function training_column_map(array $header): array {
    $map = [];
    foreach ($header as $i => $name) {
        $key = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '_', (string)$name) ?: '', '_'));
        $key = trim($key, '_');
        $aliases = [
            'course' => 'course', 'course_name' => 'course', 'courses' => 'course',
            'nature' => 'nature', 'course_nature' => 'nature', 'course_type' => 'nature', 'type' => 'nature',
            'school' => 'school', 'training_school' => 'school', 'school_name' => 'school',
            'intake' => 'intake', 'directorate' => 'directorate', 'directorates' => 'directorate',
            'unit' => 'units', 'units' => 'units',
            'start' => 'start_date', 'start_date' => 'start_date',
            'end' => 'end_date', 'end_date' => 'end_date',
            'chief_instructor' => 'chief_instructor', 'ci' => 'chief_instructor',
            'course_coordinator' => 'course_coordinator', 'coordinator' => 'course_coordinator',
            'admin' => 'admin', 'school_accountant' => 'school_accountant', 'accountant' => 'school_accountant',
            'trainer' => 'trainers', 'trainers' => 'trainers',
            'other' => 'other_management', 'other_management' => 'other_management',
            'code' => 'code', 'record_code' => 'code',
            'place' => 'place', 'status' => 'status', 'sponsor' => 'sponsor', 'notes' => 'notes',
        ];
        if (isset($aliases[$key])) $map[$aliases[$key]] = (int)$i;
    }
    return $map;
}

/** Convert Excel date serials in date columns to Y-m-d strings. */
function training_normalize_table(array $rows): array {
    if (count($rows) < 2) return $rows;
    $map = training_column_map($rows[0]);
    foreach (['start_date', 'end_date'] as $key) {
        if (!isset($map[$key])) continue;
        $col = $map[$key];
        for ($i = 1; $i < count($rows); $i++) {
            $value = trim((string)($rows[$i][$col] ?? ''));
            if (preg_match('/^\d{4,7}(\.\d+)?$/', $value)) $rows[$i][$col] = training_xlsx_date($value);
        }
    }
    return $rows;
}

/** Build a small .xlsx workbook from an array of string rows. */
function training_xlsx_bytes(array $rows, string $sheetName = 'Sheet1'): string {
    $sheetName = substr(preg_replace('/[\\\\\/?*\[\]:]/', '-', $sheetName) ?: 'Sheet1', 0, 31) ?: 'Sheet1';
    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
    foreach ($rows as $r => $row) {
        $sheet .= '<row r="'.($r + 1).'">';
        foreach ((array)$row as $c => $value) {
            $ref = training_cell_ref((int)$c, $r + 1);
            $text = htmlspecialchars((string)$value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $sheet .= '<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.$text.'</t></is></c>';
        }
        $sheet .= '</row>';
    }
    $sheet .= '</sheetData></worksheet>';

    $files = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="'.htmlspecialchars($sheetName, ENT_XML1 | ENT_QUOTES, 'UTF-8').'" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>',
        'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="1"><fill><patternFill patternType="none"/></fill></fills>'
            . '<borders count="1"><border/></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '<dxfs count="0"/>'
            . '</styleSheet>',
        'xl/worksheets/sheet1.xml' => $sheet,
    ];
    return training_zip_write($files);
}

function training_template_xlsx(): string {
    return training_xlsx_bytes(array_merge([training_upload_headers()], [training_upload_sample()]), 'Course Records');
}

function training_cell_ref(int $col, int $row): string {
    $letters = '';
    $n = $col + 1;
    while ($n > 0) {
        $n--;
        $letters = chr(65 + ($n % 26)) . $letters;
        $n = intdiv($n, 26);
    }
    return $letters.$row;
}
