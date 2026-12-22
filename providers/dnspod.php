<?php

declare(strict_types=1);

/** Provider-specific DDNS implementation. Loaded by index.php. */

require_once __DIR__ . '/../lib/common.php';

function dnspodApi(string $token, string $operation, array $parameters): array
{
    $payload = http_build_query([
        'login_token' => $token,
        'format' => 'json',
        ...$parameters,
    ], '', '&', PHP_QUERY_RFC3986);
    $response = httpRequest(
        'POST',
        'https://api.dnspod.com/' . $operation,
        ['Content-Type: application/x-www-form-urlencoded'],
        $payload
    );
    $data = jsonBody($response, 'dnspod', $operation);
    $statusCode = (string) ($data['status']['code'] ?? '');
    $emptyRecordList = $operation === 'Record.List' && $statusCode === '10';
    if ($response['status'] < 200 || $response['status'] >= 300 || ($statusCode !== '' && $statusCode !== '1' && !$emptyRecordList)) {
        appLog('DNSPod API 失败', [
            'operation' => $operation,
            'http' => $response['status'],
            'code' => $statusCode,
            'message' => $data['status']['message'] ?? '',
        ]);
        throw new RuntimeException('DNSPod 请求失败，请检查 Token 和权限');
    }
    return $data;
}

function updateDnspod(array $input, array $common): array
{
    $token = stringField($input, 'token', stringField($input, 'login_token'));
    if ($token === '') {
        fail('DNSPod 需要填写 API Token（login_token）');
    }
    $line = stringField($input, 'line', '默认');

    $domain = dnspodApi($token, 'Domain.List', ['type' => 'all', 'length' => '300']);
    $domainId = '';
    foreach (($domain['domains'] ?? []) as $item) {
        if (is_array($item) && strcasecmp((string) ($item['name'] ?? ''), $common['domain']) === 0) {
            $domainId = (string) ($item['id'] ?? '');
            break;
        }
    }
    if ($domainId === '') {
        throw new RuntimeException('DNSPod 中找不到该域名');
    }

    $listed = dnspodApi($token, 'Record.List', [
        'domain_id' => $domainId,
        'sub_domain' => $common['record'] === '@' ? '@' : $common['record'],
        'record_type' => $common['type'],
        'record_line' => $line,
        'length' => '300',
    ]);
    $record = null;
    foreach (($listed['records'] ?? []) as $item) {
        if (is_array($item)
            && strcasecmp((string) ($item['name'] ?? ''), $common['record']) === 0
            && strtoupper((string) ($item['type'] ?? '')) === $common['type']) {
            $record = $item;
            break;
        }
    }

    if ($record === null) {
        dnspodApi($token, 'Record.Create', [
            'domain_id' => $domainId,
            'sub_domain' => $common['record'],
            'record_type' => $common['type'],
            'record_line' => $line,
            'value' => $common['ip'],
            'ttl' => (string) $common['ttl'],
        ]);
        return ['action' => 'created'];
    }

    if (ipsEqual((string) ($record['value'] ?? ''), $common['ip'])) {
        return ['action' => 'unchanged'];
    }

    dnspodApi($token, 'Record.Modify', [
        'domain_id' => $domainId,
        'record_id' => (string) $record['id'],
        'sub_domain' => $common['record'],
        'record_type' => $common['type'],
        'record_line' => $line,
        'value' => $common['ip'],
        'ttl' => (string) $common['ttl'],
    ]);
    return ['action' => 'updated'];
}
