<?php

declare(strict_types=1);

/** Provider-specific DDNS implementation. Loaded by index.php. */

require_once __DIR__ . '/../lib/common.php';

function huaweiUriEncode(string $value): string
{
    return str_replace('%7E', '~', rawurlencode($value));
}

function huaweiCanonicalQuery(array $query): string
{
    $pairs = [];
    foreach ($query as $key => $value) {
        $values = is_array($value) ? $value : [$value];
        foreach ($values as $item) {
            $pairs[] = [huaweiUriEncode((string) $key), huaweiUriEncode((string) $item)];
        }
    }
    usort($pairs, static fn(array $a, array $b): int => ($a[0] . '=' . $a[1]) <=> ($b[0] . '=' . $b[1]));
    return implode('&', array_map(static fn(array $pair): string => $pair[0] . '=' . $pair[1], $pairs));
}

function huaweiRequest(
    string $method,
    string $endpoint,
    string $path,
    array $query,
    string $body,
    string $accessKey,
    string $secretKey
): array {
    $queryString = huaweiCanonicalQuery($query);
    $uri = $path === '' ? '/' : $path;
    $host = parse_url($endpoint, PHP_URL_HOST);
    if (!is_string($host) || $host === '') {
        throw new RuntimeException('华为云 Endpoint 配置错误');
    }
    $date = gmdate('Ymd\THis\Z');
    $contentType = 'application/json';
    $headersToSign = [
        'content-type' => $contentType,
        'host' => $host,
        'x-sdk-date' => $date,
    ];
    ksort($headersToSign);
    $canonicalHeaders = '';
    foreach ($headersToSign as $name => $value) {
        $canonicalHeaders .= $name . ':' . preg_replace('/\s+/', ' ', trim($value)) . "\n";
    }
    $signedHeaders = implode(';', array_keys($headersToSign));
    $canonicalRequest = strtoupper($method) . "\n"
        . $uri . "\n"
        . $queryString . "\n"
        . $canonicalHeaders . "\n"
        . $signedHeaders . "\n"
        . hash('sha256', $body);
    $stringToSign = "SDK-HMAC-SHA256\n" . $date . "\n" . hash('sha256', $canonicalRequest);
    $signature = hash_hmac('sha256', $stringToSign, $secretKey);
    $authorization = 'SDK-HMAC-SHA256 Access=' . $accessKey
        . ', SignedHeaders=' . $signedHeaders
        . ', Signature=' . $signature;
    $url = rtrim($endpoint, '/') . $uri . ($queryString !== '' ? '?' . $queryString : '');
    $response = httpRequest(strtoupper($method), $url, [
        'Content-Type: ' . $contentType,
        'Host: ' . $host,
        'X-Sdk-Date: ' . $date,
        'Authorization: ' . $authorization,
    ], $body);
    $data = jsonBody($response, 'huaweicloud', $path);
    ensureDnsSuccess($response, $data, 'huaweicloud', $path);
    if (isset($data['error_code']) || isset($data['error_msg'])) {
        appLog('华为云 DNS API 失败', [
            'operation' => $path,
            'http' => $response['status'],
            'code' => $data['error_code'] ?? '',
            'message' => $data['error_msg'] ?? '',
        ]);
        throw new RuntimeException('华为云 DNS 请求失败，请检查 AK/SK、区域和权限');
    }
    return $data;
}

function updateHuaweiCloud(array $input, array $common): array
{
    $accessKey = stringField($input, 'access_key', stringField($input, 'access_key_id'));
    $secretKey = stringField($input, 'secret_key', stringField($input, 'access_key_secret'));
    $region = stringField($input, 'region', 'cn-north-4');
    $endpoint = stringField($input, 'endpoint', 'https://dns.' . $region . '.myhuaweicloud.com');
    if ($accessKey === '' || $secretKey === '') {
        fail('华为云需要填写 AK 和 SK');
    }
    if (!preg_match('/^[a-z0-9-]+$/i', $region)) {
        fail('华为云 Region 格式不合法');
    }

    $zones = huaweiRequest('GET', $endpoint, '/v2/zones', ['name' => $common['domain'] . '.'], '', $accessKey, $secretKey);
    $zoneId = '';
    foreach (($zones['zones'] ?? []) as $zone) {
        if (is_array($zone) && rtrim(strtolower((string) ($zone['name'] ?? '')), '.') === $common['domain']) {
            $zoneId = (string) ($zone['id'] ?? '');
            break;
        }
    }
    if ($zoneId === '') {
        throw new RuntimeException('华为云 DNS 中找不到该公网域名 Zone');
    }

    $fqdn = $common['record'] === '@'
        ? $common['domain'] . '.'
        : $common['record'] . '.' . $common['domain'] . '.';
    $records = huaweiRequest('GET', $endpoint, '/v2/zones/' . rawurlencode($zoneId) . '/recordsets', [
        'name' => $fqdn,
        'type' => $common['type'],
    ], '', $accessKey, $secretKey);
    $record = null;
    foreach (($records['recordsets'] ?? []) as $item) {
        if (is_array($item)
            && rtrim(strtolower((string) ($item['name'] ?? '')), '.') === rtrim(strtolower($fqdn), '.')
            && strtoupper((string) ($item['type'] ?? '')) === $common['type']) {
            $record = $item;
            break;
        }
    }
    $body = json_encode([
        'name' => $fqdn,
        'type' => $common['type'],
        'ttl' => $common['ttl'],
        'records' => [$common['ip']],
    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

    if ($record === null) {
        huaweiRequest('POST', $endpoint, '/v2/zones/' . rawurlencode($zoneId) . '/recordsets', [], $body, $accessKey, $secretKey);
        return ['action' => 'created'];
    }

    $values = $record['records'] ?? [];
    if (is_array($values) && count($values) === 1 && ipsEqual((string) $values[0], $common['ip'])) {
        return ['action' => 'unchanged'];
    }

    huaweiRequest('PUT', $endpoint, '/v2/zones/' . rawurlencode($zoneId) . '/recordsets/' . rawurlencode((string) $record['id']), [], $body, $accessKey, $secretKey);
    return ['action' => 'updated'];
}
