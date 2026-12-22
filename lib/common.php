<?php

declare(strict_types=1);

/**
 * Shared runtime helpers for the DDNS provider adapters.
 */

function appLog(string $message, array $context = []): void
{
    $suffix = $context === []
        ? ''
        : ' ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    error_log('[DDNS] ' . date('c') . ' ' . $message . $suffix);
}

function jsonResponse(bool $ok, string $message, array $data = [], int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => $ok,
        'message' => $message,
        ...$data,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function fail(string $message, int $status = 400): never
{
    jsonResponse(false, $message, [], $status);
}

function stringField(array $data, string $name, string $default = ''): string
{
    $value = $data[$name] ?? $default;
    if (is_int($value) || is_float($value)) {
        return trim((string) $value);
    }
    return is_string($value) ? trim($value) : '';
}

function httpRequest(
    string $method,
    string $url,
    array $headers = [],
    string $body = ''
): array {
    $curl = curl_init();
    if ($curl === false) {
        throw new RuntimeException('无法初始化 cURL');
    }

    $options = [
        CURLOPT_URL => $url,
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => false,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT => 'DDNS-Unified-Console/1.0',
    ];
    if ($body !== '') {
        $options[CURLOPT_POSTFIELDS] = $body;
    }
    curl_setopt_array($curl, $options);

    $response = curl_exec($curl);
    $error = curl_error($curl);
    $errno = curl_errno($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);

    if ($response === false || $errno !== 0) {
        throw new RuntimeException('DNS 服务网络请求失败: ' . ($error !== '' ? $error : 'cURL error ' . $errno));
    }

    return ['status' => $status, 'body' => (string) $response];
}

function jsonBody(array $response, string $provider, string $operation): array
{
    try {
        $data = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        appLog('DNS API 返回无效 JSON', [
            'provider' => $provider,
            'operation' => $operation,
            'http' => $response['status'],
            'error' => $exception->getMessage(),
        ]);
        throw new RuntimeException('DNS 服务返回格式错误');
    }

    if (!is_array($data)) {
        throw new RuntimeException('DNS 服务返回格式错误');
    }
    return $data;
}

function ensureDnsSuccess(array $response, array $data, string $provider, string $operation): void
{
    if ($response['status'] < 200 || $response['status'] >= 300) {
        appLog('DNS API HTTP 错误', [
            'provider' => $provider,
            'operation' => $operation,
            'http' => $response['status'],
            'body' => substr($response['body'], 0, 1000),
        ]);
        throw new RuntimeException('DNS 服务请求失败，请检查凭据、区域和权限');
    }
}
