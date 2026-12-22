<?php

declare(strict_types=1);

/**
 * Minimal Aliyun DNS DDNS API.
 *
 * The client must submit the address explicitly in POST field `ip`.
 * This endpoint never derives an address from REMOTE_ADDR or proxy headers.
 */

const ALIYUN_ENDPOINT = 'https://alidns.aliyuncs.com/';
const ALIYUN_VERSION = '2015-01-09';
const REQUEST_TIMEOUT = 15;

header('Content-Type: application/json; charset=utf-8');

function respond(bool $ok, string $message, array $data = [], int $status = 200): never
{
    http_response_code($status);
    echo json_encode(
        ['ok' => $ok, 'message' => $message] + $data,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

function requestField(string $name, string $default = ''): string
{
    $value = $_POST[$name] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

function aliyunEncode(string $value): string
{
    return str_replace(['+', '*', '%7E'], ['%20', '%2A', '~'], rawurlencode($value));
}

function aliyunSignature(array $parameters, string $secret): string
{
    ksort($parameters);
    $canonical = [];

    foreach ($parameters as $key => $value) {
        $canonical[] = aliyunEncode((string) $key) . '=' . aliyunEncode((string) $value);
    }

    $stringToSign = 'POST&%2F&' . aliyunEncode(implode('&', $canonical));
    return base64_encode(hash_hmac('sha1', $stringToSign, $secret . '&', true));
}

/** @return array<string, mixed> */
function aliyunRequest(string $accessKeyId, string $accessKeySecret, array $parameters): array
{
    $parameters += [
        'Format' => 'JSON',
        'SignatureMethod' => 'HMAC-SHA1',
        'SignatureNonce' => bin2hex(random_bytes(16)),
        'SignatureVersion' => '1.0',
        'AccessKeyId' => $accessKeyId,
        'Version' => ALIYUN_VERSION,
        'Timestamp' => gmdate('Y-m-d\\TH:i:s\\Z'),
    ];
    $parameters['Signature'] = aliyunSignature($parameters, $accessKeySecret);

    $query = http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
    $handle = curl_init(ALIYUN_ENDPOINT . '?' . $query);
    if ($handle === false) {
        throw new RuntimeException('无法初始化 HTTPS 请求');
    }

    curl_setopt_array($handle, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => '',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => REQUEST_TIMEOUT,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
    ]);

    $body = curl_exec($handle);
    $error = curl_error($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    curl_close($handle);

    if ($body === false || $error !== '') {
        throw new RuntimeException('阿里云 HTTPS 请求失败');
    }

    $result = json_decode($body, true);
    if (!is_array($result)) {
        throw new RuntimeException('阿里云返回了无效响应');
    }

    if ($status < 200 || $status >= 300 || isset($result['Code'])) {
        $code = is_scalar($result['Code'] ?? null) ? (string) $result['Code'] : '';
        $message = is_scalar($result['Message'] ?? null) ? (string) $result['Message'] : '';
        error_log('AliDNS API error: ' . $code . ' ' . $message);
        throw new RuntimeException('阿里云 DNS 请求失败');
    }

    return $result;
}

function validDomain(string $domain): bool
{
    $pattern = '/^(?=.{1,253}\\.?$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\\.)+[a-z]{2,63}$/i';

    return strlen($domain) <= 253
        && preg_match($pattern, rtrim($domain, '.')) === 1;
}

function validRecord(string $record): bool
{
    return $record === '@'
        || preg_match('/^(?=.{1,253}$)[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/i', $record) === 1;
}

function sameIp(string $left, string $right): bool
{
    $leftPacked = @inet_pton($left);
    $rightPacked = @inet_pton($right);
    return $leftPacked !== false && $leftPacked === $rightPacked;
}

function updateRecord(
    string $accessKeyId,
    string $accessKeySecret,
    string $domain,
    string $record,
    string $type,
    string $ip,
    int $ttl
): array {
    $records = aliyunRequest($accessKeyId, $accessKeySecret, [
        'Action' => 'DescribeDomainRecords',
        'DomainName' => $domain,
        'RRKeyWord' => $record,
        'Type' => $type,
        'Line' => 'default',
        'PageSize' => '100',
        'PageNumber' => '1',
    ]);

    $matched = null;
    foreach (($records['DomainRecords']['Record'] ?? []) as $item) {
        if (!is_array($item)) {
            continue;
        }

        $itemRecord = strtoupper((string) ($item['RR'] ?? ''));
        $itemType = strtoupper((string) ($item['Type'] ?? ''));
        $itemLine = strtolower((string) ($item['Line'] ?? 'default'));

        if ($itemRecord === strtoupper($record) && $itemType === $type && $itemLine === 'default') {
            $matched = $item;
            break;
        }
    }

    if ($matched === null) {
        $created = aliyunRequest($accessKeyId, $accessKeySecret, [
            'Action' => 'AddDomainRecord',
            'DomainName' => $domain,
            'RR' => $record,
            'Type' => $type,
            'Value' => $ip,
            'TTL' => (string) $ttl,
            'Line' => 'default',
        ]);

        if (empty($created['RecordId'])) {
            throw new RuntimeException('阿里云记录创建失败');
        }

        return ['action' => 'created', 'record_id' => (string) $created['RecordId']];
    }

    $recordId = (string) ($matched['RecordId'] ?? '');
    if ($recordId === '') {
        throw new RuntimeException('阿里云记录缺少 RecordId');
    }

    if (sameIp((string) ($matched['Value'] ?? ''), $ip)) {
        return ['action' => 'unchanged', 'record_id' => $recordId];
    }

    $updated = aliyunRequest($accessKeyId, $accessKeySecret, [
        'Action' => 'UpdateDomainRecord',
        'RecordId' => $recordId,
        'RR' => $record,
        'Type' => $type,
        'Value' => $ip,
        'TTL' => (string) $ttl,
        'Line' => 'default',
    ]);

    if ((string) ($updated['RecordId'] ?? '') !== $recordId) {
        throw new RuntimeException('阿里云记录更新失败');
    }

    return ['action' => 'updated', 'record_id' => $recordId];
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(false, '只接受 POST 请求', [], 405);
}

$accessKeyId = requestField('access_key_id');
$accessKeySecret = requestField('access_key_secret');
$domain = strtolower(rtrim(requestField('domain'), '.'));
$record = requestField('record', '@');
$type = strtoupper(requestField('type', 'A'));
$ip = requestField('ip');
$ttlText = requestField('ttl', '600');

if ($accessKeyId === '' || $accessKeySecret === '') {
    respond(false, '缺少阿里云 AccessKey ID 或 AccessKey Secret', [], 400);
}
if (!validDomain($domain)) {
    respond(false, 'domain 无效', [], 400);
}
if (!validRecord($record)) {
    respond(false, 'record 无效', [], 400);
}
if (!in_array($type, ['A', 'AAAA'], true)) {
    respond(false, 'type 只能是 A 或 AAAA', [], 400);
}
if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_IPV6) === false) {
    respond(false, 'ip 不是有效的 IPv4 或 IPv6 地址', [], 400);
}
if (($type === 'A' && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false)
    || ($type === 'AAAA' && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false)) {
    respond(false, 'type 与 ip 地址族不匹配', [], 400);
}
if (!ctype_digit($ttlText) || (int) $ttlText < 60 || (int) $ttlText > 86400) {
    respond(false, 'ttl 必须是 60 到 86400 之间的整数', [], 400);
}

try {
    $result = updateRecord(
        $accessKeyId,
        $accessKeySecret,
        $domain,
        $record,
        $type,
        $ip,
        (int) $ttlText
    );

    respond(true, 'DDNS 更新完成', [
        'type' => $type,
        'ip' => $ip,
        'action' => $result['action'],
    ]);
} catch (Throwable $exception) {
    error_log('AliDNS DDNS error: ' . $exception->getMessage());
    respond(false, $exception->getMessage(), [], 502);
}
