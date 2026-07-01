<?php
/**
 * Secure Internal Database Admin Panel
 *
 * Single-file PHP + PDO + Bootstrap 5 utility for internal maintenance.
 *
 * Recommended location:
 * - Keep this outside public web root whenever possible.
 * - If it must be web-accessible, use a random filename, IP allowlist, HTTPS,
 *   strong password hash, and delete it immediately after maintenance.
 */

declare(strict_types=1);

session_start();

function loadEnvFile(string $path): array
{
    if (!is_file($path) || !is_readable($path)) {
        return [];
    }

    $env = [];
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    foreach ($lines ?: [] as $line) {
        $line = trim($line);

        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }

        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);

        if (
            (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
            (str_starts_with($value, "'") && str_ends_with($value, "'"))
        ) {
            $value = substr($value, 1, -1);
        }

        $env[$key] = $value;
    }

    return $env;
}

function envValue(array $env, string $key, mixed $default = null): mixed
{
    return array_key_exists($key, $env) && $env[$key] !== '' ? $env[$key] : $default;
}

$env = loadEnvFile(__DIR__ . '/../.env');

/* -------------------------------------------------------------------------
 | Configuration
 |------------------------------------------------------------------------- */
$config = [
    'app_name' => 'Database Pilot',
    'db' => [
        'host' => envValue($env, 'DB_HOST', '127.0.0.1'),
        'port' => envValue($env, 'DB_PORT', '3306'),
        'name' => envValue($env, 'DB_DATABASE', ''),
        'user' => envValue($env, 'DB_USERNAME', 'root'),
        'pass' => envValue($env, 'DB_PASSWORD', ''),
        'charset' => envValue($env, 'DB_CHARSET', 'utf8mb4'),
    ],

    // Prefer a password_hash() value. Plain text is allowed for quick local use.
    // Generate a hash with: php -r "echo password_hash('ChangeMeNow', PASSWORD_DEFAULT), PHP_EOL;"
    'password_hash' => '',
    'plain_password_fallback' => 'ChangeMeNow',

    // Leave empty to allow all IPs. Example: ['127.0.0.1', '::1', '192.168.1.20']
    'allowed_ips' => [],

    // File path is relative to this PHP file.
    'activity_log_file' => __DIR__ . '/database_admin_panel.log',

    // Query runner limits.
    'max_select_rows' => 500,
    'max_sql_length' => 20000,
];

/* -------------------------------------------------------------------------
 | Helpers
 |------------------------------------------------------------------------- */
function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function clientIp(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
}

function logActivity(string $message): void
{
    global $config;

    $line = sprintf(
        "[%s] ip=%s user=%s %s%s",
        date('Y-m-d H:i:s'),
        clientIp(),
        $_SESSION['db_admin_authenticated'] ?? false ? 'authenticated' : 'guest',
        $message,
        PHP_EOL
    );

    @file_put_contents($config['activity_log_file'], $line, FILE_APPEND | LOCK_EX);
}

function isIpAllowed(): bool
{
    global $config;

    return empty($config['allowed_ips']) || in_array(clientIp(), $config['allowed_ips'], true);
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verifyCsrf(): void
{
    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        throw new RuntimeException('Invalid CSRF token. Refresh the page and try again.');
    }
}

function isAuthenticated(): bool
{
    return !empty($_SESSION['db_admin_authenticated']);
}

function passwordIsValid(string $password): bool
{
    global $config;

    if (!empty($config['password_hash'])) {
        return password_verify($password, $config['password_hash']);
    }

    return hash_equals((string) $config['plain_password_fallback'], $password);
}

function pdo(): PDO
{
    static $pdo = null;
    global $config;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $db = $config['db'];
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $db['host'],
        $db['port'],
        $db['name'],
        $db['charset']
    );

    $pdo = new PDO($dsn, $db['user'], $db['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}

function getTables(): array
{
    global $config;

    $stmt = pdo()->prepare(
        'SELECT TABLE_NAME, TABLE_ROWS
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = :schema AND TABLE_TYPE = "BASE TABLE"
         ORDER BY TABLE_NAME'
    );
    $stmt->execute(['schema' => $config['db']['name']]);

    return $stmt->fetchAll();
}

function validTableNames(): array
{
    return array_map(static fn ($row) => $row['TABLE_NAME'], getTables());
}

function sanitizeSelectedTables(array $selected): array
{
    $valid = validTableNames();
    $clean = [];

    foreach ($selected as $table) {
        $table = (string) $table;

        // Strict identifier safety plus allow only tables that actually exist.
        if (preg_match('/^[A-Za-z0-9_]+$/', $table) && in_array($table, $valid, true)) {
            $clean[] = $table;
        }
    }

    return array_values(array_unique($clean));
}

function quoteIdentifier(string $identifier): string
{
    return '`' . str_replace('`', '``', $identifier) . '`';
}

function validateSql(string $sql): string
{
    global $config;

    $sql = trim($sql);

    if ($sql === '') {
        throw new RuntimeException('SQL query cannot be empty.');
    }

    if (strlen($sql) > $config['max_sql_length']) {
        throw new RuntimeException('SQL query is too long.');
    }

    $withoutTrailingSemicolon = rtrim($sql, " \t\n\r\0\x0B;");
    if (str_contains($withoutTrailingSemicolon, ';')) {
        throw new RuntimeException('Only one SQL statement is allowed at a time.');
    }

    $blocked = [
        'drop database',
        'drop schema',
        'create database',
        'create schema',
        'grant ',
        'revoke ',
        'load_file',
        'into outfile',
        'into dumpfile',
        'shutdown',
        'kill ',
        'set password',
    ];

    $normalized = strtolower(preg_replace('/\s+/', ' ', $sql));
    foreach ($blocked as $term) {
        if (str_contains($normalized, $term)) {
            throw new RuntimeException('Blocked dangerous SQL operation: ' . trim($term));
        }
    }

    if (!preg_match('/^\s*(select|insert|update|delete|show|describe|desc|alter|create)\b/i', $sql)) {
        throw new RuntimeException(
            'Allowed SQL starts with SELECT, INSERT, UPDATE, DELETE, SHOW, DESCRIBE, ALTER, or CREATE.'
        );
    }

    return $sql;
}

function queryReturnsRows(string $sql): bool
{
    return preg_match('/^\s*(select|show|describe|desc)\b/i', $sql) === 1;
}

function recentActivity(): array
{
    global $config;

    if (!is_file($config['activity_log_file'])) {
        return [];
    }

    $lines = file($config['activity_log_file'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    return array_slice(array_reverse($lines ?: []), 0, 50);
}

/* -------------------------------------------------------------------------
 | Controller
 |------------------------------------------------------------------------- */
$alerts = [];
$queryResult = null;
$lastSql = '';

if (!isIpAllowed()) {
    http_response_code(403);
    logActivity('blocked_ip');
    exit('Access denied for IP: ' . h(clientIp()));
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verifyCsrf();

        $action = $_POST['action'] ?? '';

        if ($action === 'login') {
            $password = (string) ($_POST['password'] ?? '');

            if (passwordIsValid($password)) {
                $_SESSION['db_admin_authenticated'] = true;
                session_regenerate_id(true);
                logActivity('login_success');
                $alerts[] = ['success', 'Access granted.'];
            } else {
                logActivity('login_failed');
                $alerts[] = ['danger', 'Invalid password.'];
            }
        }

        if ($action === 'logout') {
            logActivity('logout');
            $_SESSION = [];
            session_destroy();
            session_start();
            $alerts[] = ['success', 'Logged out.'];
        }

        if (!isAuthenticated() && !in_array($action, ['login', 'logout'], true)) {
            throw new RuntimeException('Please authenticate first.');
        }

        if ($action === 'truncate') {
            $selectedTables = sanitizeSelectedTables($_POST['tables'] ?? []);
            $confirm = (string) ($_POST['confirm_text'] ?? '');

            if ($selectedTables === []) {
                throw new RuntimeException('Select at least one valid table.');
            }

            if ($confirm !== 'TRUNCATE') {
                throw new RuntimeException('Type TRUNCATE exactly to confirm.');
            }

            pdo()->exec('SET FOREIGN_KEY_CHECKS=0');
            try {
                foreach ($selectedTables as $table) {
                    pdo()->exec('TRUNCATE TABLE ' . quoteIdentifier($table));
                    logActivity('truncated_table table=' . $table);
                }
            } finally {
                pdo()->exec('SET FOREIGN_KEY_CHECKS=1');
            }

            $alerts[] = ['success', 'Truncated tables: ' . implode(', ', $selectedTables)];
        }

        if ($action === 'run_sql') {
            $lastSql = (string) ($_POST['sql'] ?? '');
            $sql = validateSql($lastSql);

            // PDO prepared statements are used for execution. Manual SQL cannot
            // be parameterized automatically, so validation limits what can run.
            $stmt = pdo()->prepare($sql);
            $stmt->execute();

            if (queryReturnsRows($sql)) {
                global $config;
                $rows = $stmt->fetchAll();
                $rows = array_slice($rows, 0, $config['max_select_rows']);
                $columns = [];

                foreach ($rows as $row) {
                    $columns = array_values(array_unique(array_merge($columns, array_keys($row))));
                }

                $queryResult = [
                    'columns' => $columns,
                    'rows' => $rows,
                    'count' => count($rows),
                ];

                $alerts[] = ['success', 'Query returned ' . count($rows) . ' row(s).'];
            } else {
                $alerts[] = ['success', 'Query executed. Affected rows: ' . $stmt->rowCount()];
            }

            logActivity('ran_sql type=' . strtok(strtoupper(trim($sql)), " \t\r\n"));
        }
    }
} catch (Throwable $e) {
    logActivity('error message="' . str_replace('"', "'", $e->getMessage()) . '"');
    $alerts[] = ['danger', $e->getMessage()];
}

$tables = [];
if (isAuthenticated()) {
    try {
        $tables = getTables();
    } catch (Throwable $e) {
        $alerts[] = ['danger', 'Could not fetch tables: ' . $e->getMessage()];
    }
}

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($config['app_name']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f4f6f9; }
        .navbar { box-shadow: 0 8px 24px rgba(15, 23, 42, .18); }
        .card { border: 0; border-radius: .85rem; box-shadow: 0 10px 28px rgba(15, 23, 42, .08); }
        .table-list { max-height: 420px; overflow: auto; }
        .sql-editor { font-family: Consolas, Monaco, "Courier New", monospace; min-height: 220px; resize: vertical; }
        .small-muted { color: #64748b; font-size: .875rem; }
        .danger-zone { border: 1px solid rgba(220, 53, 69, .24); }
        .activity-log { max-height: 280px; overflow: auto; font-family: Consolas, Monaco, "Courier New", monospace; }
    </style>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container-fluid px-3 px-lg-4">
        <span class="navbar-brand fw-semibold"><?= h($config['app_name']) ?></span>
        <div class="d-flex align-items-center gap-2">
            <span class="badge text-bg-secondary d-none d-sm-inline">IP <?= h(clientIp()) ?></span>
            <?php if (isAuthenticated()): ?>
                <form method="post" class="m-0">
                    <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                    <input type="hidden" name="action" value="logout">
                    <button class="btn btn-outline-light btn-sm">Logout</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</nav>

<main class="container-fluid px-3 px-lg-4 py-4">
    <?php foreach ($alerts as [$type, $message]): ?>
        <div class="alert alert-<?= h($type) ?> alert-dismissible fade show" role="alert">
            <?= h($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endforeach; ?>

    <?php if (!isAuthenticated()): ?>
        <div class="row justify-content-center">
            <div class="col-md-8 col-lg-5">
                <div class="card">
                    <div class="card-body p-4">
                        <h1 class="h4 mb-2">Secure Access</h1>
                        <p class="small-muted mb-4">Enter the maintenance password to open Database Pilot.</p>
                        <form method="post">
                            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                            <input type="hidden" name="action" value="login">
                            <div class="mb-3">
                                <label class="form-label">Password</label>
                                <input type="password" name="password" class="form-control form-control-lg" required autofocus>
                            </div>
                            <button class="btn btn-dark w-100">Unlock Panel</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="row g-4">
            <div class="col-xl-4">
                <div class="card danger-zone">
                    <div class="card-body">
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                            <div>
                                <h2 class="h5 mb-1">Tables</h2>
                                <div class="small-muted"><?= count($tables) ?> table(s) found in <?= h($config['db']['name']) ?></div>
                            </div>
                            <span class="badge text-bg-danger">Danger Zone</span>
                        </div>

                        <form method="post" id="truncateForm">
                            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                            <input type="hidden" name="action" value="truncate">
                            <input type="hidden" name="confirm_text" id="confirmText">

                            <div class="d-flex gap-2 mb-3">
                                <button type="button" class="btn btn-outline-dark btn-sm" id="selectAll">Select All</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" id="unselectAll">Unselect All</button>
                            </div>

                            <div class="table-list border rounded bg-white">
                                <table class="table table-sm align-middle mb-0">
                                    <thead class="table-light sticky-top">
                                    <tr>
                                        <th style="width:42px"></th>
                                        <th>Table</th>
                                        <th class="text-end">Rows</th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ($tables as $table): ?>
                                        <tr>
                                            <td>
                                                <input class="form-check-input table-check" type="checkbox" name="tables[]"
                                                       value="<?= h($table['TABLE_NAME']) ?>">
                                            </td>
                                            <td><code><?= h($table['TABLE_NAME']) ?></code></td>
                                            <td class="text-end">
                                                <span class="badge text-bg-light"><?= h($table['TABLE_ROWS'] ?? '0') ?></span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <button type="button" class="btn btn-danger w-100 mt-3" data-bs-toggle="modal"
                                    data-bs-target="#truncateModal">
                                Truncate Selected Tables
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-xl-8">
                <div class="card">
                    <div class="card-body">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                            <div>
                                <h2 class="h5 mb-1">SQL Query Runner</h2>
                                <div class="small-muted">Allowed: SELECT, INSERT, UPDATE, DELETE, SHOW, DESCRIBE, ALTER, CREATE</div>
                            </div>
                            <span class="badge text-bg-dark">One statement only</span>
                        </div>

                        <form method="post">
                            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                            <input type="hidden" name="action" value="run_sql">
                            <textarea name="sql" class="form-control sql-editor mb-3" spellcheck="false"
                                      placeholder="SELECT * FROM users LIMIT 25;"><?= h($lastSql ?: ($_POST['sql'] ?? '')) ?></textarea>
                            <button class="btn btn-primary">Run Query</button>
                        </form>

                        <?php if ($queryResult): ?>
                            <hr class="my-4">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <h3 class="h6 mb-0">Query Results</h3>
                                <span class="badge text-bg-success"><?= h($queryResult['count']) ?> row(s)</span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-bordered table-striped table-sm align-middle">
                                    <thead class="table-dark">
                                    <tr>
                                        <?php foreach ($queryResult['columns'] as $column): ?>
                                            <th><?= h($column) ?></th>
                                        <?php endforeach; ?>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ($queryResult['rows'] as $row): ?>
                                        <tr>
                                            <?php foreach ($queryResult['columns'] as $column): ?>
                                                <td><?= h($row[$column] ?? '') ?></td>
                                            <?php endforeach; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card mt-4">
                    <div class="card-body">
                        <h2 class="h5 mb-3">Activity Log</h2>
                        <div class="activity-log bg-dark text-light rounded p-3 small">
                            <?php $activity = recentActivity(); ?>
                            <?php if ($activity): ?>
                                <?php foreach ($activity as $line): ?>
                                    <div><?= h($line) ?></div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="text-secondary">No activity yet.</div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="truncateModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title">Confirm Truncate</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-2">This permanently removes all rows from the selected table(s).</p>
                        <p class="fw-semibold mb-2">Type <code>TRUNCATE</code> to confirm.</p>
                        <input type="text" class="form-control" id="confirmInput" autocomplete="off">
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-danger" id="confirmTruncate">Truncate Now</button>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    document.getElementById('selectAll')?.addEventListener('click', function () {
        document.querySelectorAll('.table-check').forEach(cb => cb.checked = true);
    });

    document.getElementById('unselectAll')?.addEventListener('click', function () {
        document.querySelectorAll('.table-check').forEach(cb => cb.checked = false);
    });

    document.getElementById('confirmTruncate')?.addEventListener('click', function () {
        const selected = document.querySelectorAll('.table-check:checked');
        const confirmValue = document.getElementById('confirmInput').value;

        if (!selected.length) {
            alert('Select at least one table.');
            return;
        }

        if (confirmValue !== 'TRUNCATE') {
            alert('Type TRUNCATE exactly.');
            return;
        }

        document.getElementById('confirmText').value = confirmValue;
        document.getElementById('truncateForm').submit();
    });
</script>
</body>
</html>
