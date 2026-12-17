<?php
declare(strict_types=1);

// One-time copy of the database for the move to new hosting.
// Answers only while the server has MIGRATION_EXPORT=1 set. The copy is encrypted
// with the public key below, so only the holder of the matching private key can
// read it; nothing secret is stored here. Remove this file once the move is done.

if ((string) getenv('MIGRATION_EXPORT') !== '1') {
    http_response_code(404);
    exit;
}

const MIGRATION_PUBLIC_KEY = <<<'KEY'
-----BEGIN PUBLIC KEY-----
MIIBojANBgkqhkiG9w0BAQEFAAOCAY8AMIIBigKCAYEAqPgodWHJHpdLUGUtgZ/U
buZiWl4ZotfBfvcQlCJDeOLO7WovbYMpLyNev+yOPnQKoap0PvLkuTkGoDpeYiVD
fnb1Quse+ATR5n4c202EpKFyhzJ8CtuhF7u+Sjm85t0QpwNdMHg17F+WV1EoZm/N
7lA0JirTBPZZWsrngJOjYZ1FjjI3dXytv+kavD1dzdJid8UbOIKEChXa6frzz6Ab
ip7a8bxiMaIBnZ8ca8KTddLOnDp6wr0t1SSoSPzJAwog+HoGgSsGt06cxm1xBj1x
x/2qzUXuNYVdaDs3sT9JB6wW55WAM2pF2c4AqRQ4ul/gLPML8Hf2gn5LEUx/LwMs
zMqDpj8pEtmL632E4GkA3r4j9xJQ8OEH3mcIO5cYoGtSd9pa/2CZ9z2dSxWND47c
I3r6xq+F9Ho1wtVT0In6tTiJkzIcZ0gzvX2kDWmU1BkmnWFY3yaFJmu//+ypiQsV
bx4YhumtoYVTVdmZW0FsWGHeMTPVf8dK/6BV0/ayX4jVAgMBAAE=
-----END PUBLIC KEY-----
KEY;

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

$plain = (string) json_encode($out, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
$key = random_bytes(32);
$iv = random_bytes(12);
$tag = '';
$cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
$wrapped = '';
if ($cipher === false || !openssl_public_encrypt($key, $wrapped, MIGRATION_PUBLIC_KEY, OPENSSL_PKCS1_OAEP_PADDING)) {
    http_response_code(500);
    exit;
}

echo json_encode([
    'key' => base64_encode($wrapped),
    'iv' => base64_encode($iv),
    'tag' => base64_encode($tag),
    'data' => base64_encode($cipher),
]);
