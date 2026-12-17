# Running HRAS on XAMPP / Apache (MySQL + SQLite offline mode)

HRAS normally connects to MySQL/MariaDB through PDO. It also keeps a local
SQLite copy so the application continues to work when MySQL is unavailable;
offline changes are replayed to MySQL automatically when it reconnects.
Defaults match a standard XAMPP install:

| Setting | Default | Where to override |
|---|---|---|
| DB mode | `auto` | `DB_DRIVER` (`auto`, `mysql`, `sqlite`) |
| Host | `127.0.0.1` | `DB_HOST` |
| Port | `3306` | `DB_PORT` |
| Database | `hras` | `DB_NAME` |
| User | `root` | `DB_USER` |
| Password | *(blank)* | `DB_PASS` |
| Charset | `utf8mb4` | `DB_CHARSET` |
| Offline file | `data/hras_offline.sqlite` | `DB_SQLITE_PATH` |
| MySQL probe timeout | `2` seconds | `DB_MYSQL_TIMEOUT` |
| Mirror refresh interval | `300` seconds | `DB_MIRROR_TTL` |
| Offline probe cooldown | `30` seconds | `DB_OFFLINE_PROBE_COOLDOWN` |

Overrides can be set in `includes/config.local.php` (copy
`includes/config.local.php.example`), or as environment variables / Apache
`SetEnv` directives. The legacy `data/mdd.sqlite` is an import source only;
runtime offline data lives in `data/hras_offline.sqlite`.

> In this installation XAMPP is at `C:\Users\user\Desktop\Xampp`. Paths below
> use `<XAMPP>` as a placeholder — substitute your actual XAMPP folder.

---

## 1. Install / prepare XAMPP

1. Install XAMPP with **Apache**, **MySQL/MariaDB**, **PHP** and **phpMyAdmin**.
2. Enable the `pdo_mysql` PHP extension in `php.ini` (it is enabled by default
   in XAMPP). To import a legacy SQLite database, also enable `pdo_sqlite`.
3. Start **Apache** and **MySQL** in the XAMPP control panel.

> If MySQL itself will not start because of corrupt privilege tables (for
> example `Incorrect file format 'db'`), repair or reinstall the XAMPP MySQL
> data directory. The HRAS code is not involved in that failure.

---

## 2. Point Apache at `public/`

The app generates absolute URLs such as `/login.php`, so Apache's document
root must be the project's `public/` directory. Do **not** leave DocumentRoot
at `htdocs/hras/`, or links and redirects will break.

Add `Listen 8080` to `<XAMPP>\apache\conf\httpd.conf` and this virtual host to
`<XAMPP>\apache\conf\extra\httpd-vhosts.conf` (port 8080 avoids needing a
hosts-file entry):

```apache
<VirtualHost *:8080>
    ServerName localhost
    DocumentRoot "C:/Users/user/Desktop/HRAS/public"

    <Directory "C:/Users/user/Desktop/HRAS/public">
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
        DirectoryIndex index.php
    </Directory>

    <Directory "C:/Users/user/Desktop/HRAS/includes">
        Require all denied
    </Directory>

    <Directory "C:/Users/user/Desktop/HRAS/data">
        Require all denied
    </Directory>

    ErrorLog  "logs/hras-error.log"
    CustomLog "logs/hras-access.log" combined
</VirtualHost>
```

Restart Apache. The app will be available at **http://localhost:8080/**.
phpMyAdmin remains available on port 80 at **http://localhost/phpmyadmin**.

Adjust the paths if the project is installed somewhere other than
`C:\Users\user\Desktop\HRAS`.

---

## 3. Create the database

Open **http://localhost/phpmyadmin** and create a database named `hras` with
`utf8mb4_unicode_ci` collation. With a default XAMPP install the user is
`root` with a blank password, so no further configuration is needed.

If you changed the MySQL password or use a different database/user, copy the
example local config:

```powershell
copy includes\config.local.php.example includes\config.local.php
```

Edit `includes/config.local.php` with the real values. This file is
git-ignored, so it will not be committed.

### Online / offline behaviour

With the default `DB_DRIVER=auto`, HRAS probes MySQL when online. If it is
reachable, HRAS uses MySQL and periodically refreshes
`data/hras_offline.sqlite` from it. If MySQL is down, the same request uses the
local SQLite file instead and shows an **Offline** badge in the header.
Writes made while offline are journalled; on the first successful MySQL
connection afterwards they are replayed in order and the local mirror is
refreshed.

Sync work is kept out of the sign-in path: replay and mirror refresh run on the
first authenticated request after reconnecting, not while the login page loads.
While MySQL is known to be down, re-probing is paused for
`DB_OFFLINE_PROBE_COOLDOWN` seconds so offline pages stay fast. Set
`DB_DRIVER=mysql` to disable the fallback, or `DB_DRIVER=sqlite` to run a
standalone offline installation.

The offline file must be writable by the PHP process. Delete it to rebuild the
offline copy from MySQL on the next successful connection.

Alternatively set environment variables in the virtual host:

```apache
SetEnv DB_HOST "127.0.0.1"
SetEnv DB_PORT "3306"
SetEnv DB_NAME "hras"
SetEnv DB_USER "hras_user"
SetEnv DB_PASS "secret"
SetEnv DB_DRIVER "auto"
SetEnv DB_SQLITE_PATH "C:/path/to/hras/data/hras_offline.sqlite"
```

Restart Apache after changing `httpd-vhosts.conf`.

---

## 4. Fresh install

Open **http://localhost:8080/**. On the first request the application
automatically:

1. Creates all 34 tables plus `schema_migrations` in the `hras` database
   (schema version **23**, InnoDB / `utf8mb4`).
2. Seeds regions, directorates, units, leave types and demo accounts.
3. Installs the daily-status intake guard trigger.

Log in with the seeded Super Admin account `admin` / `admin123`, then change
the password immediately.

No SQL dump needs to be imported manually.

---

## 5. Import existing data from `data/mdd.sql`

The legacy `data/mdd.sqlite` has been converted into a ready-to-import MySQL
dump: **`data/mdd.sql`**. It contains the final schema, 1,635 legacy rows, the
schema version, and the intake guard triggers.

1. In phpMyAdmin, click **Import** (no need to select a database first).
2. Choose `data/mdd.sql` and click **Go**.

Or from the command line (again, no database name needed):

```powershell
<XAMPP>\mysql\bin\mysql.exe -u root < data\mdd.sql
```

The dump starts with `CREATE DATABASE IF NOT EXISTS hras` and `USE hras`, which
fixes the `#1046 - No database selected` error.

The dump:

- Uses `CREATE TABLE IF NOT EXISTS`, so it will not destroy existing tables.
- Uses `INSERT IGNORE`, so re-importing will not duplicate rows.
- Converts ISO-8601 timestamps to `DATETIME`, normalises course statuses, sets
  legacy NULL/blank `on_courses.intake` values to `Legacy`, and skips the few
  known orphaned `daily_status` / `report_actions` rows that MySQL foreign keys
  reject.
- Drops the intake triggers before loading rows and recreates them afterwards,
  so re-importing into an existing database does not fail with
  `#1644 - Course intake is required`.

If `data/mdd.sqlite` changes later, regenerate the dump with:

```powershell
<XAMPP>\php\php.exe tools\export_sqlite_to_sql.php
```

The direct SQLite importer is still available as an alternative:

```powershell
<XAMPP>\php\php.exe tools\import_sqlite.php
```

With Docker, mount `data/mdd.sql` into the container and import it with
`docker compose exec -T web mysql -h db -uroot -phas < /var/www/html/data/mdd.sql`,
or mount `mdd.sqlite` and use `tools/import_sqlite.php`.

After the import finishes, open **http://localhost:8080/** and log in with the
legacy credentials (the imported dump uses `admin` / `Admin@123`; a fresh
install uses `admin` / `admin123`).

---

## 6. Docker / Apache alternative

A containerised Apache + MariaDB setup is also included:

```bash
docker compose up -d --build
# http://localhost:8080
```

It starts a `mariadb:10.11` service, waits for it in the web container's
entrypoint, and creates the schema on first request. Credentials are read from
`.env`/compose variables (`DB_NAME`, `DB_USER`, `DB_PASS`,
`DB_ROOT_PASSWORD`).

---

## 7. Troubleshooting

| Symptom | Fix |
|---|---|
| `could not find driver` | Enable `php_pdo_mysql` in XAMPP's `php.ini` and restart Apache. |
| `SQLSTATE[HY000] [2002] No connection could be made... actively refused` | MySQL is not running. With `DB_DRIVER=auto` HRAS keeps working from `data/hras_offline.sqlite`; start MySQL in XAMPP to sync back. Use `DB_DRIVER=mysql` if you want the old hard failure. |
| MySQL starts then stops with `Incorrect file format 'db'` | The XAMPP `mysql` system database is corrupt. Rebuild it (for example with `mysql_install_db.exe`) while backing up `<XAMPP>\mysql\data\mysql`; user databases can be left in place. |
| `Access denied for user 'root'@'localhost'` | Create `includes/config.local.php` with the correct `DB_USER` / `DB_PASS`. |
| `#1046 - No database selected` | Regenerate `data/mdd.sql` with `php tools/export_sqlite_to_sql.php`; the dump now creates and `USE`s `hras` itself. |
| `#1644 - Course intake is required` | Regenerate the dump; legacy NULL/blank intakes are now set to `Legacy` and old triggers are dropped before data is loaded. |
| `Unknown database 'hras'` | Create the `hras` database in phpMyAdmin, or set `DB_NAME` to an existing one. |
| Redirects to `/public/...` or 404s | Set Apache DocumentRoot to the project's `public/` directory and restart Apache. |
| `The pdo_sqlite PHP extension is required` | Only needed to regenerate/convert `mdd.sqlite`; enable `pdo_sqlite` in `php.ini` and restart PHP CLI. |
| Blank page / 500 | Check `<XAMPP>\apache\logs\error.log` and PHP's error log. |
