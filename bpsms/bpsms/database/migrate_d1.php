<?php
/**
 * Idempotent Cloudflare D1 database initializer / migrator for BPSMS.
 * Usage (CLI): php database/migrate_d1.php
 */
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once dirname(__DIR__) . '/classes/D1Env.php';

$accountId  = d1_env(array('CF_ACCOUNT_ID', 'CLOUDFLARE_ACCOUNT_ID'));
$apiToken   = d1_env(array('CF_API_TOKEN', 'CLOUDFLARE_API_TOKEN'));
$databaseId = d1_env(array('CF_D1_DATABASE_ID', 'D1_DATABASE_ID'));

if ($accountId === '' || $apiToken === '' || $databaseId === '') {
    fwrite(STDERR, "Missing Cloudflare D1 credentials (CF_ACCOUNT_ID, CF_API_TOKEN, CF_D1_DATABASE_ID).\n");
    exit(1);
}

$sqlFile = __DIR__ . '/bpsms_d1.sql';
if (!is_file($sqlFile)) {
    fwrite(STDERR, "SQL file not found: {$sqlFile}\n");
    exit(1);
}

$sql = file_get_contents($sqlFile);
if ($sql === false || trim($sql) === '') {
    fwrite(STDERR, "SQL file is empty.\n");
    exit(1);
}

function d1_api_post($url, $token, $payload) {
    $json = json_encode($payload);
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $json,
            CURLOPT_HTTPHEADER     => array(
                'Authorization: Bearer ' . $token,
                'Content-Type: application/json',
            ),
            CURLOPT_TIMEOUT        => 60,
        ));
        $body = curl_exec($ch);
        $err  = curl_error($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($body === false) {
            return array('ok' => false, 'error' => $err ?: 'cURL request failed');
        }
        return array('ok' => ($code >= 200 && $code < 300), 'code' => $code, 'data' => json_decode($body, true), 'raw' => $body);
    }

    $ctx = stream_context_create(array(
        'http' => array(
            'method'        => 'POST',
            'header'        => "Authorization: Bearer {$token}\r\nContent-Type: application/json\r\n",
            'content'       => $json,
            'timeout'       => 60,
            'ignore_errors' => true,
        ),
    ));
    $body = @file_get_contents($url, false, $ctx);
    if ($body === false) {
        $err = error_get_last();
        return array('ok' => false, 'error' => $err ? $err['message'] : 'HTTP stream failed');
    }
    return array('ok' => true, 'data' => json_decode($body, true), 'raw' => $body);
}

$endpoint = "https://api.cloudflare.com/client/v4/accounts/{$accountId}/d1/database/{$databaseId}/query";

echo "Applying bpsms_d1.sql to Cloudflare D1 ({$databaseId})...\n";
$res = d1_api_post($endpoint, $apiToken, array('sql' => $sql));

if (!$res['ok'] || empty($res['data']['success'])) {
    fwrite(STDERR, "Migration failed:\n");
    fwrite(STDERR, ($res['raw'] ?? $res['error'] ?? 'Unknown error') . "\n");
    exit(1);
}

echo "Migration SQL executed successfully! Statements processed: " . count($res['data']['result']) . "\n";

// Verify all tables and row counts
$tablesRes = d1_api_post($endpoint, $apiToken, array(
    'sql' => "SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' AND name NOT LIKE '_cf_%' ORDER BY name;"
));

if (empty($tablesRes['data']['success'])) {
    fwrite(STDERR, "Failed to query sqlite_master.\n");
    exit(1);
}

$tables = $tablesRes['data']['result'][0]['results'] ?? array();
echo "Tables in D1 (" . count($tables) . "):\n";
foreach ($tables as $row) {
    $tname = $row['name'];
    $cntRes = d1_api_post($endpoint, $apiToken, array('sql' => "SELECT COUNT(*) AS cnt FROM `{$tname}`;"));
    $cnt = $cntRes['data']['result'][0]['results'][0]['cnt'] ?? '?';
    echo "  - {$tname}: {$cnt} rows\n";
}
