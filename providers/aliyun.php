<?php

declare(strict_types=1);

/** Provider-specific DDNS implementation. Loaded by index.php. */

require_once __DIR__ . '/../lib/common.php';

function aliyunPercentEncode(string $value): string
{
    return str_replace(['+', '*', '%7E'], ['%20', '%2A', '~'], urlencode($value));
}

function aliyunSign(array $parameters, string $secret): string
{
    ksort($parameters);
    $canonical = '';
    foreach ($parameters as $key => $value) {
        $canonical .= '&' . aliyunPercentEncode((string) $key) . '=' . aliyunPercentEncode((string) $value);
    }
    $stringToSign = 'POST&%2F&' . aliyunPercentEncode(substr($canonical, 1));
    return base64_encode(hash_hmac('sha1', $stringToSign, $secret . '&', true));
}

function aliyunApi(string $id, string $secret, array $parameters, string $operation): array
{
    $params = [
        'Format' => 'JSON',
        'Version' => '2015-01-09',
        'AccessKeyId' => $id,
        'SignatureMethod' => 'HMAC-SHA1',
        'SignatureNonce' => bin2hex(random_bytes(16)),
        'SignatureVersion' => '1.0',
        'Timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        ...$parameters,
    ];
    $params['Signature'] = aliyunSign($params, $secret);
    $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    $response = httpRequest('POST', 'https://alidns.aliyuncs.com/?' . $query, [], '');
    $data = jsonBody($response, 'aliyun', $operation);
    if (isset($data['Code']) || $response['status'] < 200 || $response['status'] >= 300) {
        appLog('阿里云 DNS API 失败', [
            'operation' => $operation,
            'http' => $response['status'],
            'code' => $data['Code'] ?? '',
            'message' => $data['Message'] ?? '',
            'request_id' => $data['RequestId'] ?? '',
        ]);
        throw new RuntimeException('阿里云 DNS 请求失败，请检查 AccessKey 和权限');
    }
    return $data;
}

function updateAliyun(array $input, array $common): array
{
    $id = stringField($input, 'access_key_id', stringField($input, 'id'));
    $secret = stringField($input, 'access_key_secret', stringField($input, 'secret'));
    if ($id === '' || $secret === '') {
        fail('阿里云需要填写 AccessKey ID 和 AccessKey Secret');
    }

    $search = aliyunApi($id, $secret, [
        'Action' => 'DescribeDomainRecords',
        'DomainName' => $common['domain'],
        'PageSize' => '500',
        'RRKeyWord' => $common['record'],
        'Type' => $common['type'],
    ], 'DescribeDomainRecords');

    $record = null;
    foreach (($search['DomainRecords']['Record'] ?? []) as $item) {
        if (is_array($item)
            && strcasecmp((string) ($item['RR'] ?? ''), $common['record']) === 0
            && strtoupper((string) ($item['Type'] ?? '')) === $common['type']) {
            $record = $item;
            break;
        }
    }

    if ($record === null) {
        $created = aliyunApi($id, $secret, [
            'Action' => 'AddDomainRecord',
            'DomainName' => $common['domain'],
            'RR' => $common['record'],
            'Type' => $common['type'],
            'Value' => $common['ip'],
            'TTL' => (string) $common['ttl'],
        ], 'AddDomainRecord');
        if (empty($created['RecordId'])) {
            throw new RuntimeException('阿里云记录创建失败');
        }
        return ['action' => 'created'];
    }

    if (ipsEqual((string) ($record['Value'] ?? ''), $common['ip'])) {
        return ['action' => 'unchanged'];
    }

    $updated = aliyunApi($id, $secret, [
        'Action' => 'UpdateDomainRecord',
        'RecordId' => (string) $record['RecordId'],
        'RR' => $common['record'],
        'Type' => $common['type'],
        'Value' => $common['ip'],
        'TTL' => (string) $common['ttl'],
    ], 'UpdateDomainRecord');
    if (empty($updated['RecordId'])) {
        throw new RuntimeException('阿里云记录更新失败');
    }
    return ['action' => 'updated'];
}
