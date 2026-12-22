<?php

declare(strict_types=1);

/**
 * DDNS Unified Console
 * PHP 8.1+, requires cURL.
 *
 * GET  /index.php              plain-text request log
 * POST /index.php (JSON)       {"action":"update", ...}
 * POST /index.php (form data)  compatible with RouterOS / simple clients
 */

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

const APP_NAME = 'DDNS Unified Console';
const MAX_BODY_BYTES = 1024 * 1024;

require_once __DIR__ . '/lib/common.php';

function requestPayload(): array
{
    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    if (str_contains($contentType, 'application/json')) {
        $length = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($length > MAX_BODY_BYTES) {
            fail('请求体过大', 413);
        }
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }
        try {
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            fail('JSON 请求格式错误');
        }
        return is_array($data) ? $data : [];
    }
    return is_array($_POST) ? $_POST : [];
}

function validateCommon(array $input): array
{
    $provider = strtolower(stringField($input, 'provider'));
    $provider = [
        'aliyundns' => 'aliyun',
        'aliyun_dns' => 'aliyun',
        'huawei' => 'huaweicloud',
        'huawei_cloud' => 'huaweicloud',
        'huaweicloud_dns' => 'huaweicloud',
    ][$provider] ?? $provider;
    if (!in_array($provider, ['aliyun', 'dnspod', 'huaweicloud'], true)) {
        fail('provider 只能是 aliyun、dnspod 或 huaweicloud');
    }

    $domain = strtolower(trim(stringField($input, 'domain'), " .\t\n\r\0\x0B"));
    $record = strtolower(stringField($input, 'record'));
    $type = strtoupper(stringField($input, 'type', 'A'));
    $ip = stringField($input, 'ip');
    $ttl = (int) stringField($input, 'ttl', '600');

    $domainPattern = '/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i';
    if (!preg_match($domainPattern, $domain)) {
        fail('domain 域名格式不合法');
    }
    if (!preg_match('/^(?:@|(?:\*|[a-z0-9_-]+)(?:\.[a-z0-9_-]+)*)$/i', $record)) {
        fail('record 主机记录格式不合法');
    }
    if (!in_array($type, ['A', 'AAAA'], true)) {
        fail('type 只支持 A 或 AAAA');
    }
    if ($ip === '') {
        $ip = requestClientIp();
    }
    $flag = $type === 'A' ? FILTER_FLAG_IPV4 : FILTER_FLAG_IPV6;
    if (!filter_var($ip, FILTER_VALIDATE_IP, $flag)) {
        fail(($type === 'A' ? 'IPv4' : 'IPv6') . ' 地址格式不合法');
    }
    if ($ttl < 1 || $ttl > 86400) {
        fail('TTL 必须在 1 到 86400 秒之间');
    }

    return compact('provider', 'domain', 'record', 'type', 'ip', 'ttl');
}

require_once __DIR__ . '/providers/aliyun.php';
require_once __DIR__ . '/providers/dnspod.php';
require_once __DIR__ . '/providers/huaweicloud.php';

function updateRecord(array $input): array
{
    $common = validateCommon($input);
    $result = match ($common['provider']) {
        'aliyun' => updateAliyun($input, $common),
        'dnspod' => updateDnspod($input, $common),
        'huaweicloud' => updateHuaweiCloud($input, $common),
    };
    $messages = [
        'created' => '记录创建成功',
        'updated' => '记录更新成功',
        'unchanged' => '记录无变化，无需更新',
    ];
    return [
        ...$result,
        'provider' => $common['provider'],
        'domain' => $common['domain'],
        'record' => $common['record'],
        'type' => $common['type'],
        'ip' => $common['ip'],
        'message' => $messages[$result['action']] . '：' . $common['record'] . '.' . $common['domain'] . ' → ' . $common['ip'],
    ];
}

function requestLogContext(array $input = []): array
{
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/index.php');
    $userAgent = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    $proxyAddress = validIp((string) ($_SERVER['REMOTE_ADDR'] ?? '')) ?? '';
    $clientAddress = requestClientIp();

    return [
        'method' => strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
        'uri' => substr($uri, 0, 500),
        'remote_addr' => $clientAddress,
        ...($proxyAddress !== '' && $proxyAddress !== $clientAddress ? ['proxy_addr' => $proxyAddress] : []),
        'content_type' => (string) ($_SERVER['CONTENT_TYPE'] ?? ''),
        'content_length' => (int) ($_SERVER['CONTENT_LENGTH'] ?? 0),
        'user_agent' => substr($userAgent, 0, 300),
        'action' => stringField($input, 'action', 'update'),
        'provider' => stringField($input, 'provider'),
        'domain' => stringField($input, 'domain'),
        'record' => stringField($input, 'record'),
        'type' => strtoupper(stringField($input, 'type')),
    ];
}

$requestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$requestLog = requestLogContext();
appLog('收到请求', $requestLog);

if ($requestMethod !== 'POST') {
    header('Content-Type: text/plain; charset=utf-8');
    echo "DDNS API request log\n";
    foreach ($requestLog as $name => $value) {
        if ($value === '') {
            continue;
        }
        echo $name . ': ' . (is_scalar($value) ? (string) $value : json_encode($value)) . "\n";
    }
    exit;
}

try {
    $input = requestPayload();
    appLog('DDNS 更新参数', requestLogContext($input));
    if (stringField($input, 'action', 'update') !== 'update') {
        fail('暂只支持 update 操作');
    }
    $result = updateRecord($input);
    jsonResponse(true, $result['message'], $result);
} catch (RuntimeException $exception) {
    appLog($exception->getMessage(), requestLogContext($input ?? []));
    jsonResponse(false, $exception->getMessage(), [], 502);
} catch (Throwable $exception) {
    appLog('未处理异常', [
        ...requestLogContext($input ?? []),
        'error' => $exception->getMessage(),
    ]);
    jsonResponse(false, '服务器内部错误，请查看日志', [], 500);
}
