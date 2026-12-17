<?php
declare(strict_types=1);

// One-time copy of the database for the move to new hosting.
// Answers only while the server has MIGRATION_TOKEN set (32+ characters) and the
// request sends the same value in the X-Migration-Token header. Otherwise 404.
// Remove this file once the move is done.

$token = (string) (getenv('MIGRATION_TOKEN') ?: '');
$sent = (string) ($_SERVER['HTTP_X_MIGRATION_TOKEN'] ?? '');

if (strlen($token) < 32 || !hash_equals($token, $sent)) {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/config/db.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

$pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
$pdo->exec("SET time_zone = '+00:00'");

$out = ['tables' => []];

foreach ($pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as [$table, $kind]) {
    if ($kind !== 'BASE TABLE') {
        continue;
    }

    $create = $pdo->query('SHOW CREATE TABLE `' . str_replace('`', '``', $table) . '`')->fetch(PDO::FETCH_NUM)[1];
    $columns = [];
    $binary = [];
    foreach ($pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '``', $table) . '`')->fetchAll(PDO::FETCH_ASSOC) as $column) {
        $columns[] = $column['Field'];
        $binary[] = (bool) preg_match('/blob|binary/i', (string) $column['Type']);
    }

    $rows = [];
    $hash = hash_init('sha256');
    foreach ($pdo->query('SELECT * FROM `' . str_replace('`', '``', $table) . '` ORDER BY 1')->fetchAll(PDO::FETCH_NUM) as $row) {
        $line = [];
        foreach ($row as $i => $value) {
            $line[] = $value === null ? null : ($binary[$i] ? base64_encode((string) $value) : (string) $value);
        }
        hash_update($hash, json_encode($line, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
        $rows[] = $line;
    }

    $out['tables'][] = [
        'name' => $table,
        'create' => $create,
        'columns' => $columns,
        'binary' => $binary,
        'count' => count($rows),
        'sha256' => hash_final($hash),
        'rows' => $rows,
    ];
}

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
