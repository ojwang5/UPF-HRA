<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

/**
 * Dual database adapter (online MySQL / offline SQLite).
 *
 * The application code keeps using MySQL-flavoured SQL. When the active
 * connection is SQLite, HRAS_PDO rewrites the small set of MySQL-isms used in
 * this project before handing the statement to PDO. Offline writes are copied
 * to a journal (through a second, raw connection so lastInsertId() stays
 * correct) and replayed to MySQL when the server becomes reachable again.
 */

/* ------------------------------------------------------------------ */
/* Driver helpers                                                      */
/* ------------------------------------------------------------------ */

function db_is_sqlite(?PDO $pdo = null): bool {
    if ($pdo === null) $pdo = $GLOBALS['hras_pdo'] ?? null;
    if (!$pdo instanceof PDO) return defined('DB_DRIVER') && DB_DRIVER === 'sqlite';
    try {
        return strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite';
    } catch (Throwable $e) {
        return false;
    }
}

/** 'mysql' or 'sqlite' for the PDO currently used by db(). */
function db_active_driver(): string {
    return db_is_sqlite() ? 'sqlite' : 'mysql';
}

/** State is stored inside the offline SQLite file, not as loose repo files. */
function db_state_pdo(): ?PDO {
    $dir = dirname(DB_SQLITE_PATH);
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    if (!is_file(DB_SQLITE_PATH)) return null;
    try {
        $pdo = new PDO('sqlite:' . DB_SQLITE_PATH, '', '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('CREATE TABLE IF NOT EXISTS hras_state (
            state_key VARCHAR(64) PRIMARY KEY,
            state_value TEXT NULL
        )');
        return $pdo;
    } catch (Throwable $e) {
        return null;
    }
}

function db_state_get(string $key): ?string {
    $pdo = db_state_pdo();
    if ($pdo === null) return null;
    try {
        $st = $pdo->prepare('SELECT state_value FROM hras_state WHERE state_key=?');
        $st->execute([$key]);
        $value = $st->fetchColumn();
        return $value === false ? null : (string)$value;
    } catch (Throwable $e) {
        return null;
    }
}

function db_state_set(string $key, ?string $value): void {
    try {
        $pdo = db_state_pdo();
        if ($pdo === null) return;
        if ($value === null) {
            $pdo->prepare('DELETE FROM hras_state WHERE state_key=?')->execute([$key]);
        } else {
            $st = $pdo->prepare('INSERT INTO hras_state (state_key,state_value) VALUES (?,?)
                                ON CONFLICT(state_key) DO UPDATE SET state_value=excluded.state_value');
            $st->execute([$key, $value]);
        }
    } catch (Throwable $e) {
        // State tracking must never break a request.
    }
}

function db_mark_offline(bool $offline): void {
    db_state_set('offline_at', $offline ? date('c') : null);
}

function db_was_offline(): bool {
    return db_state_get('offline_at') !== null;
}

/** True when an auto-mode request should try MySQL again after being offline. */
function db_probe_due(): bool {
    $value = db_state_get('last_probe_at');
    $stamp = $value === null ? 0 : (int)strtotime($value);
    return !$stamp || (time() - $stamp) >= DB_OFFLINE_PROBE_COOLDOWN;
}

function db_mark_probe(): void {
    db_state_set('last_probe_at', date('c'));
}

/* ------------------------------------------------------------------ */
/* SQL translation: MySQL -> SQLite                                    */
/* ------------------------------------------------------------------ */

/** Translate a MySQL statement into SQLite syntax. */
function db_sqlite_sql(string $sql): string {
    // Keep standalone MySQL current-time expressions usable in SQLite.
    $sql = preg_replace('/\bNOW\(\)/i', 'CURRENT_TIMESTAMP', $sql) ?? $sql;
    $sql = preg_replace('/\bCURDATE\(\)/i', "date('now')", $sql) ?? $sql;

    // Upserts: ON DUPLICATE KEY UPDATE col=VALUES(col) -> ON CONFLICT DO UPDATE
    $sql = preg_replace_callback(
        '/\bON\s+DUPLICATE\s+KEY\s+UPDATE\b(.*?)(;?\s*$)/is',
        static function (array $m): string {
            $body = preg_replace(
                '/\bVALUES\s*\(\s*`?([A-Za-z_][A-Za-z0-9_]*)`?\s*\)/i',
                'excluded.$1',
                $m[1]
            ) ?? $m[1];
            return ' ON CONFLICT DO UPDATE SET' . $body . $m[2];
        },
        $sql
    ) ?? $sql;

    // INSERT IGNORE / REPLACE / UPDATE IGNORE
    $sql = preg_replace('/\bINSERT\s+IGNORE\s+INTO\b/i', 'INSERT OR IGNORE INTO', $sql) ?? $sql;
    $sql = preg_replace('/\bREPLACE\s+INTO\b/i', 'INSERT OR REPLACE INTO', $sql) ?? $sql;
    $sql = preg_replace('/\bUPDATE\s+IGNORE\b/i', 'UPDATE OR IGNORE', $sql) ?? $sql;

    // INTERVAL arithmetic. Placeholders are kept as bound parameters.
    $units = [
        'DAY' => 'days', 'MONTH' => 'months', 'MINUTE' => 'minutes',
        'HOUR' => 'hours', 'SECOND' => 'seconds',
    ];
    $sql = preg_replace_callback(
        '/\bDATE_SUB\s*\(\s*(NOW\(\)|CURDATE\(\))\s*,\s*INTERVAL\s+(\?|\d+)\s+(DAY|MONTH|MINUTE|HOUR|SECOND)\s*\)/i',
        static function (array $m) use ($units): string {
            $fn = strtoupper($m[1]) === 'CURDATE()' ? 'date' : 'datetime';
            $unit = $units[strtoupper($m[3])];
            $amount = $m[2] === '?' ? "' -' || CAST(? AS INTEGER)" : (string)(-(int)$m[2]);
            if ($m[2] === '?') {
                return "{$fn}('now', '-' || CAST(? AS INTEGER) || ' {$unit}')";
            }
            return "{$fn}('now', '{$amount} {$unit}')";
        },
        $sql
    ) ?? $sql;

    // NOW() - INTERVAL n DAY (used by the transfer watch)
    $sql = preg_replace_callback(
        '/\b(NOW\(\)|CURDATE\(\))\s*-\s*INTERVAL\s+(\d+)\s+(DAY|MONTH|MINUTE|HOUR|SECOND)\b/i',
        static function (array $m) use ($units): string {
            $fn = strtoupper($m[1]) === 'CURDATE()' ? 'date' : 'datetime';
            return $fn . "('now', '-" . (int)$m[2] . ' ' . $units[strtoupper($m[3])] . "')";
        },
        $sql
    ) ?? $sql;

    // DATE_FORMAT(col,'%Y-%m') -> strftime('%Y-%m', col)
    $sql = preg_replace(
        '/\bDATE_FORMAT\s*\(\s*([^,]+),\s*\'([^\']*)\'\s*\)/i',
        'strftime(\'$2\', $1)',
        $sql
    ) ?? $sql;

    // GROUP_CONCAT(x SEPARATOR ',') -> GROUP_CONCAT(x, ',')
    $sql = preg_replace(
        '/\bGROUP_CONCAT\s*\((.*?)\s+SEPARATOR\s+(\'[^\']*\')\)/is',
        'GROUP_CONCAT($1, $2)',
        $sql
    ) ?? $sql;

    $sql = preg_replace('/\bCHAR_LENGTH\s*\(/i', 'length(', $sql) ?? $sql;

    // CAST(x AS UNSIGNED) is used by File Management registry ordering. SQLite
    // accepts arbitrary type names but does not give UNSIGNED integer affinity.
    // This only runs on non-DDL statements, so all occurrences are CAST targets.
    $sql = preg_replace('/\bAS\s+UNSIGNED\b/i', 'AS INTEGER', $sql) ?? $sql;

    // MySQL backtick quoting is accepted by SQLite, so it is left untouched.
    return $sql;
}

/**
 * Convert one MySQL CREATE TABLE statement into one or more SQLite statements.
 * Inline KEY definitions become separate CREATE INDEX statements because
 * SQLite does not allow them inside CREATE TABLE.
 *
 * @return string[]
 */
function db_ddl_to_sqlite(string $sql): array {
    $table = '';
    if (preg_match('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z0-9_]+)`?/i', $sql, $m)) {
        $table = $m[1];
    }

    // Remove MySQL table options.
    $sql = preg_replace('/\s*ENGINE\s*=\s*\w+.*$/is', '', $sql) ?? $sql;

    // Integer type equivalents.
    $sql = preg_replace('/\bINT\s+UNSIGNED\b/i', 'INTEGER', $sql) ?? $sql;
    $sql = preg_replace('/\bBIGINT\s+UNSIGNED\b/i', 'INTEGER', $sql) ?? $sql;
    $sql = preg_replace('/\bTINYINT\s*\(\s*\d+\s*\)/i', 'INTEGER', $sql) ?? $sql;
    $sql = preg_replace('/\bTINYINT\b/i', 'INTEGER', $sql) ?? $sql;
    $sql = preg_replace('/\bINT\b/i', 'INTEGER', $sql) ?? $sql;

    // AUTOINCREMENT must follow INTEGER PRIMARY KEY in SQLite.
    $sql = preg_replace(
        '/\bINTEGER\s+NOT\s+NULL\s+AUTO_INCREMENT\s+PRIMARY\s+KEY\b/i',
        'INTEGER PRIMARY KEY AUTOINCREMENT',
        $sql
    ) ?? $sql;
    $sql = preg_replace('/\bAUTO_INCREMENT\b/i', '', $sql) ?? $sql;

    // Named inline unique keys -> unnamed UNIQUE constraints.
    $sql = preg_replace('/\bUNIQUE\s+KEY\s+[A-Za-z0-9_]+\s*\(/i', 'UNIQUE (', $sql) ?? $sql;

    // MySQL prefix indexes (e.g. response(64)) are not supported by SQLite;
    // index the whole column instead.
    $sql = preg_replace('/\b([A-Za-z0-9_]+)\((\d+)\)/', '$1', $sql) ?? $sql;

    // Extract inline non-unique keys into standalone indexes.
    $indexes = [];
    $sql = preg_replace_callback(
        '/^\s*KEY\s+([A-Za-z0-9_]+)\s*\(([^)]*)\)\s*,?\s*$/im',
        static function (array $m) use (&$indexes, $table): string {
            if ($table !== '') {
                $indexes[] = "CREATE INDEX IF NOT EXISTS {$m[1]} ON {$table} ({$m[2]})";
            }
            return '';
        },
        $sql
    ) ?? $sql;

    // Generated columns: SQLite allows a type name, but CAST(... AS CHAR) is
    // not a valid SQLite type; TEXT is the equivalent.
    $sql = preg_replace('/\bAS\s+CHAR\b/i', 'AS TEXT', $sql) ?? $sql;

    // Remove dangling commas before closing parenthesis.
    $sql = preg_replace('/,\s*(\)\s*;?\s*$)/', '$1', $sql) ?? $sql;

    return array_merge([trim($sql)], $indexes);
}

/** Prepare DDL for the given driver: one statement for MySQL, several for SQLite. */
function db_ddl_statements(PDO $pdo, string $sql): array {
    return db_is_sqlite($pdo) ? db_ddl_to_sqlite($sql) : [$sql];
}

/* ------------------------------------------------------------------ */
/* PDO subclasses                                                      */
/* ------------------------------------------------------------------ */

class HRAS_Statement extends PDOStatement {
    /** @internal Set by HRAS_PDO::prepare()/query(). */
    public ?HRAS_PDO $hrasOwner = null;
    public string $hrasSql = '';

    protected function __construct(HRAS_PDO $owner) {
        $this->hrasOwner = $owner;
    }

    public function execute(?array $params = null): bool {
        $ok = parent::execute($params);
        if ($ok && $this->hrasSql !== '') {
            $this->hrasOwner->hrasJournal($this->hrasSql, $params ?? [], $this);
        }
        return $ok;
    }
}

class HRAS_PDO extends PDO {
    private bool $sqlite = false;
    private bool $suppressJournal = false;
    private int $txDepth = 0;
    /** @var array<int,array{sql:string,params:array,id:?string}> */
    private array $pending = [];

    public function __construct(string $dsn, string $user = '', string $pass = '', array $options = []) {
        parent::__construct($dsn, $user, $pass, $options);
        $this->sqlite = strtolower((string)$this->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite';
        if ($this->sqlite) {
            $this->setAttribute(PDO::ATTR_STATEMENT_CLASS, [HRAS_Statement::class, [$this]]);
            $this->sqliteFunctions();
            $this->exec('PRAGMA foreign_keys = ON');
            $this->exec('PRAGMA busy_timeout = 5000');

            // Create the offline journal table eagerly and defer all journal
            // INSERTs until the request ends. Writing on this connection (with
            // journaling suppressed) avoids SQLite lock conflicts with a second
            // connection and preserves lastInsertId() for domain inserts.
            $previous = $this->suppressJournal;
            $this->suppressJournal = true;
            try {
                $this->initJournal();
            } catch (Throwable $e) {
                error_log('HRAS offline journal init: ' . $e->getMessage());
            } finally {
                $this->suppressJournal = $previous;
            }
            register_shutdown_function(function (): void { $this->flushPending(); });
        }
    }

    private function sqliteFunctions(): void {
        // php's SQLite driver exposes sqliteCreateFunction on PDO. These keep
        // MySQL-style date/time and string calls working in translated SQL.
        $this->sqliteCreateFunction('NOW', static fn(): string => date('Y-m-d H:i:s'), 0);
        $this->sqliteCreateFunction('CURDATE', static fn(): string => date('Y-m-d'), 0);
        $this->sqliteCreateFunction('IFNULL', static fn($a, $b) => $a ?? $b, 2);
        $this->sqliteCreateFunction('IF', static fn($cond, $a, $b) => $cond ? $a : $b, 3);
        $this->sqliteCreateFunction('CONCAT', static fn(...$parts) => implode('', array_map('strval', $parts)), -1);
        $this->sqliteCreateFunction('REGEXP_REPLACE', static function ($s, $p, $r) {
            $pattern = '/' . str_replace('/', '\\/', (string)$p) . '/';
            return (string)preg_replace($pattern, (string)$r, (string)$s);
        }, 3);
    }

    private function sql(string $sql): string {
        return $this->sqlite ? db_sqlite_sql($sql) : $sql;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false {
        $stmt = parent::prepare($this->sql($query), $options);
        if ($stmt instanceof HRAS_Statement) $stmt->hrasSql = $query;
        return $stmt;
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
        $stmt = $fetchMode === null
            ? parent::query($this->sql($query))
            : parent::query($this->sql($query), $fetchMode, ...$fetchModeArgs);
        if ($stmt instanceof HRAS_Statement) {
            $stmt->hrasSql = $query;
            if (preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b/i', $query)) {
                $this->hrasJournal($query, []);
            }
        }
        return $stmt;
    }

    public function exec(string $statement): int|false {
        $n = parent::exec($this->sql($statement));
        if ($n !== false && preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b/i', $statement)) {
            $this->hrasJournal($statement, []);
        }
        return $n;
    }

    public function beginTransaction(): bool {
        if ($this->sqlite) $this->txDepth++;
        return parent::beginTransaction();
    }

    public function commit(): bool {
        $ok = parent::commit();
        if ($this->sqlite && $ok) {
            $this->txDepth = max(0, $this->txDepth - 1);
            if ($this->txDepth === 0) $this->flushPending();
        }
        return $ok;
    }

    public function rollBack(): bool {
        $ok = parent::rollBack();
        if ($this->sqlite) {
            $this->txDepth = max(0, $this->txDepth - 1);
            if ($this->txDepth === 0) $this->pending = [];
        }
        return $ok;
    }

    /** Record an offline write for replay after the request completes. */
    public function hrasJournal(string $sql, array $params, ?PDOStatement $stmt = null): void {
        if (!$this->sqlite || $this->suppressJournal) return;
        if (!preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b/i', $sql)) return;
        if (preg_match('/\boffline_journal\b/i', $sql)) return;

        $id = null;
        if (preg_match('/^\s*INSERT\b/i', $sql) && $stmt !== null) {
            try {
                $candidate = (string)$this->lastInsertId();
                if ($candidate !== '' && $candidate !== '0') $id = $candidate;
            } catch (Throwable $e) { /* no id available */ }
        }

        $this->pending[] = ['sql' => $sql, 'params' => $params, 'id' => $id];
    }

    private function flushPending(): void {
        if (!$this->pending || $this->txDepth > 0) return;
        $entries = $this->pending;
        $this->pending = [];
        $this->writeJournal($entries);
    }

    /** @param array<int,array{sql:string,params:array,id:?string}> $entries */
    private function writeJournal(array $entries): void {
        $previous = $this->suppressJournal;
        $this->suppressJournal = true;
        try {
            $st = $this->prepare(
                'INSERT INTO offline_journal (sql_text, params_json, insert_id) VALUES (?,?,?)'
            );
            foreach ($entries as $e) {
                $st->execute([$e['sql'], json_encode($e['params']) ?: '[]', $e['id']]);
            }
            $st->closeCursor();
        } catch (Throwable $e) {
            // Journal failures must never break the user's request.
            error_log('HRAS offline journal: ' . $e->getMessage());
        } finally {
            $this->suppressJournal = $previous;
        }
    }

    private function initJournal(): void {
        $this->exec('CREATE TABLE IF NOT EXISTS offline_journal (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            sql_text TEXT NOT NULL,
            params_json TEXT NOT NULL,
            insert_id TEXT NULL,
            replay_error TEXT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )');
    }

    /** Temporarily disable journaling (used by the mirror/import routines). */
    public function hrasSuppressJournal(bool $suppress): void {
        $this->suppressJournal = $suppress;
    }
}

/* ------------------------------------------------------------------ */
/* Connection + online maintenance                                     */
/* ------------------------------------------------------------------ */

function db_connect_mysql(): PDO {
    return new HRAS_PDO(DB_DSN, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => true,
        PDO::ATTR_TIMEOUT            => DB_MYSQL_TIMEOUT,
    ]);
}

function db_connect_sqlite(): PDO {
    $dir = dirname(DB_SQLITE_PATH);
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    if (!is_writable($dir)) {
        throw new RuntimeException('Offline database directory is not writable: ' . $dir);
    }
    $pdo = new HRAS_PDO('sqlite:' . DB_SQLITE_PATH, '', '', [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    db_mark_offline(true);
    return $pdo;
}

/**
 * Sync/schema-upgrade work is background work: never let it delay sign-in or
 * anonymous pages. Cached for the request so the one-shot skip flag is only
 * consumed once.
 */
function db_request_allows_maintenance(): bool {
    static $allow = null;
    if ($allow !== null) return $allow;

    if (PHP_SAPI === 'cli') return $allow = true; // tools/db_status.php and cron jobs
    if (!empty($_SESSION['db_skip_maintenance_once'])) {
        unset($_SESSION['db_skip_maintenance_once']);
        return $allow = false;
    }
    $script = strtolower(basename((string)($_SERVER['SCRIPT_NAME'] ?? '')));
    if ($script === 'login.php') return $allow = false;
    // Anonymous redirects have no reason to replay or mirror offline data.
    return $allow = !empty($_SESSION['user_id']);
}

/** Called by db_connect() when MySQL is reachable. */
function db_online_maintenance(PDO $mysql): void {
    if (!db_request_allows_maintenance()) return;

    // Replaying offline writes is critical (it keeps offline changes from being
    // lost), so it runs on the first authenticated request after reconnecting.
    if (db_was_offline()) {
        $failed = db_replay_journal($mysql);
        if ($failed === 0) {
            db_mark_offline(false);
            if (db_mirror_due()) db_mirror_mysql_to_sqlite($mysql);
        }
        return;
    }

    if (db_mirror_due()) {
        db_mirror_mysql_to_sqlite($mysql);
    }
}

function db_mirror_due(): bool {
    $value = db_state_get('mirror_at');
    $stamp = $value === null ? 0 : (int)strtotime($value);
    return !$stamp || (time() - $stamp) >= DB_MIRROR_TTL;
}

function db_ensure_offline_schema(PDO $sqlite): void {
    // Core tables. FM tables are added by fm_init_schema() when needed.
    if (function_exists('db_prepare_schema')) {
        db_prepare_schema($sqlite, false);
        return;
    }
    if (function_exists('init_schema')) init_schema($sqlite, false);
    if (function_exists('migrate')) migrate($sqlite);
}

/**
 * Copy all MySQL rows into the local SQLite file. Uses raw connections so
 * nothing is journaled and lastInsertId() on the request connection is safe.
 */
function db_mirror_mysql_to_sqlite(PDO $mysql): void {
    try {
        $path = DB_SQLITE_PATH;
        $dir = dirname($path);
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        $sqlite = new PDO('sqlite:' . $path, '', '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        db_ensure_offline_schema($sqlite);
        if (!function_exists('fm_init_schema')) {
            require_once __DIR__ . '/file/schema.php';
        }
        try { fm_init_schema($sqlite); } catch (Throwable $e) { /* FM tables optional */ }

        $tables = [];
        foreach ($mysql->query('SHOW TABLES')->fetchAll(PDO::FETCH_NUM) as $row) {
            $table = preg_replace('/[^A-Za-z0-9_]/', '', (string)$row[0]) ?? '';
            if ($table !== '') $tables[] = $table;
        }

        $sqlite->exec('PRAGMA foreign_keys = OFF');
        $sqlite->beginTransaction();
        foreach ($tables as $table) {
            $exists = $sqlite->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name=?");
            $exists->execute([$table]);
            if (!(int)$exists->fetchColumn()) continue;
            $sqlite->exec('DELETE FROM "' . $table . '"');
        }
        foreach ($tables as $table) {
            $cols = [];
            foreach ($sqlite->query('PRAGMA table_xinfo("' . $table . '")')->fetchAll(PDO::FETCH_ASSOC) as $c) {
                // Generated columns (hidden 2/3) cannot be written directly.
                if ((int)($c['hidden'] ?? 0) !== 0) continue;
                $cols[] = (string)$c['name'];
            }
            if (!$cols) continue;

            // Only copy columns present on both sides; a stale offline file may
            // still have an older column layout.
            $mysqlCols = [];
            foreach ($mysql->query('SHOW COLUMNS FROM `' . $table . '`')->fetchAll(PDO::FETCH_ASSOC) as $c) {
                $mysqlCols[(string)$c['Field']] = true;
            }
            $cols = array_values(array_filter($cols, static fn(string $c): bool => isset($mysqlCols[$c])));
            if (!$cols) continue;

            $sqliteQuoted = array_map(static fn(string $c): string => '"' . $c . '"', $cols);
            $mysqlQuoted  = array_map(static fn(string $c): string => '`' . $c . '`', $cols);
            $insertSql = 'INSERT OR REPLACE INTO "' . $table . '" (' . implode(',', $sqliteQuoted) . ') VALUES ('
                . implode(',', array_fill(0, count($cols), '?')) . ')';
            $ins = $sqlite->prepare($insertSql);
            foreach ($mysql->query('SELECT ' . implode(',', $mysqlQuoted) . ' FROM `' . $table . '`')
                     ->fetchAll(PDO::FETCH_NUM) as $row) {
                $ins->execute($row);
            }
        }
        $sqlite->commit();
        $sqlite->exec('PRAGMA foreign_keys = ON');

        // Release every SQLite handle before db_state_set() opens a second
        // connection to the same file; otherwise that write blocks on a lock
        // held by this mirror connection and stalls the request.
        $ins = null;
        $exists = null;
        $sqlite = null;

        db_state_set('mirror_at', date('c'));
    } catch (Throwable $e) {
        error_log('HRAS offline mirror: ' . $e->getMessage());
        try { if (isset($sqlite) && $sqlite instanceof PDO && $sqlite->inTransaction()) $sqlite->rollBack(); } catch (Throwable $e2) {}
    }
}

/** @return int Number of journal rows that could not be replayed. */
function db_replay_journal(PDO $mysql): int {
    try {
        $journal = new PDO('sqlite:' . DB_SQLITE_PATH, '', '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $journal->exec('CREATE TABLE IF NOT EXISTS offline_journal (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            sql_text TEXT NOT NULL,
            params_json TEXT NOT NULL,
            insert_id TEXT NULL,
            replay_error TEXT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )');
    } catch (Throwable $e) {
        error_log('HRAS journal replay: ' . $e->getMessage());
        return -1;
    }

    $rows = $journal->query('SELECT id, sql_text, params_json, insert_id FROM offline_journal
                             WHERE replay_error IS NULL ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $failed = 0;
    foreach ($rows as $row) {
        $sql = (string)$row['sql_text'];
        $params = json_decode((string)$row['params_json'], true);
        if (!is_array($params)) $params = [];

        // Journal SQL is kept in MySQL dialect, but any SQLite-only variant
        // written by a tool is normalised here before replay.
        $sql = preg_replace('/\bINSERT\s+OR\s+IGNORE\s+INTO\b/i', 'INSERT IGNORE INTO', $sql) ?? $sql;
        $sql = preg_replace('/\bUPDATE\s+OR\s+IGNORE\b/i', 'UPDATE IGNORE', $sql) ?? $sql;

        // Preserve offline primary keys where possible so child rows keep
        // pointing at the right parent after the replay.
        if (preg_match('/^\s*INSERT\s+(?:OR\s+\w+\s+|IGNORE\s+)?INTO\s+`?([A-Za-z0-9_]+)`?\s*\(([^)]*)\)\s*(?:VALUES|SELECT)\b/is', $sql, $m)) {
            $table = $m[1];
            $columns = $m[2];
            $alreadyHasId = (bool)preg_match('/(^|,)\s*`?id`?\s*(,|$)/i', $columns);
            if (!empty($row['insert_id']) && !$alreadyHasId) {
                try {
                    $hasId = $mysql->prepare('SHOW COLUMNS FROM `' . $table . '` LIKE \'id\'');
                    $hasId->execute();
                    if ($hasId->fetchColumn()) {
                        $sql = preg_replace(
                            '/^(\s*INSERT\s+(?:OR\s+\w+\s+|IGNORE\s+)?INTO\s+`?' . preg_quote($table, '/') . '`?\s*\()/i',
                            '$1`id`,',
                            $sql
                        ) ?? $sql;
                        array_unshift($params, (int)$row['insert_id']);
                    }
                } catch (Throwable $e) { /* table/column check is best effort */ }
            }
        }

        try {
            $mysql->prepare($sql)->execute($params);
            $journal->prepare('DELETE FROM offline_journal WHERE id=?')->execute([(int)$row['id']]);
        } catch (Throwable $e) {
            $failed++;
            $journal->prepare('UPDATE offline_journal SET replay_error=? WHERE id=?')
                ->execute([substr($e->getMessage(), 0, 250), (int)$row['id']]);
        }
    }
    return $failed;
}

/**
 * Columns that reference users(id), used when deleting a user without tripping
 * foreign keys. Works on both drivers so public/users.php stays driver-agnostic.
 *
 * @return array<int,array{tbl:string,col:string,nullable:string}>
 */
function db_user_fk_columns(PDO $pdo): array {
    if (db_is_sqlite($pdo)) {
        $out = [];
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")
            ->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $table) {
            $table = (string)$table;
            if ($table === '' || $table === 'users') continue;
            $notNull = [];
            foreach ($pdo->query('PRAGMA table_info("' . $table . '")')->fetchAll(PDO::FETCH_ASSOC) as $c) {
                $notNull[(string)$c['name']] = (int)($c['notnull'] ?? 0) === 1;
            }
            $fks = $pdo->query('PRAGMA foreign_key_list("' . $table . '")')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($fks as $fk) {
                if ((string)($fk['table'] ?? '') !== 'users' || (string)($fk['to'] ?? '') !== 'id') continue;
                $col = (string)($fk['from'] ?? '');
                if ($col === '') continue;
                $out[] = [
                    'tbl' => $table,
                    'col' => $col,
                    'nullable' => ($notNull[$col] ?? false) ? 'NO' : 'YES',
                ];
            }
        }
        return $out;
    }

    $st = $pdo->prepare("
        SELECT k.TABLE_NAME AS tbl, k.COLUMN_NAME AS col, c.IS_NULLABLE AS nullable
        FROM information_schema.KEY_COLUMN_USAGE k
        JOIN information_schema.COLUMNS c
          ON c.TABLE_SCHEMA = k.TABLE_SCHEMA
         AND c.TABLE_NAME = k.TABLE_NAME
         AND c.COLUMN_NAME = k.COLUMN_NAME
        WHERE k.TABLE_SCHEMA = DATABASE()
          AND k.REFERENCED_TABLE_NAME = 'users'
          AND k.REFERENCED_COLUMN_NAME = 'id'
    ");
    $st->execute();
    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

/** Small status helper for the UI. */
function db_status(): array {
    $driver = db_active_driver();
    $offline = $driver === 'sqlite';
    $pending = 0;
    $failed = 0;
    if (is_file(DB_SQLITE_PATH)) {
        try {
            $j = new PDO('sqlite:' . DB_SQLITE_PATH, '', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT]);
            $j->exec('CREATE TABLE IF NOT EXISTS offline_journal (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                sql_text TEXT NOT NULL,
                params_json TEXT NOT NULL,
                insert_id TEXT NULL,
                replay_error TEXT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )');
            $pending = (int)$j->query('SELECT COUNT(*) FROM offline_journal WHERE replay_error IS NULL')->fetchColumn();
            $failed = (int)$j->query('SELECT COUNT(*) FROM offline_journal WHERE replay_error IS NOT NULL')->fetchColumn();
        } catch (Throwable $e) { /* ignore */ }
    }
    return [
        'driver' => $driver,
        'mode' => $offline ? 'offline (SQLite)' : 'online (MySQL)',
        'sqlite_path' => DB_SQLITE_PATH,
        'pending' => $pending,
        'failed' => $failed,
    ];
}
