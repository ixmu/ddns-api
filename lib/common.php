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

function validIp(string $value): ?string
{
    $value = trim($value, " \t\n\r\0\x0B\"'");
    if ($value === '') {
        return null;
    }

    if ($value[0] === '[') {
        $end = strpos($value, ']');
        if ($end !== false) {
            $value = substr($value, 1, $end - 1);
        }
    } elseif (substr_count($value, ':') === 1) {
        [$host, $port] = explode(':', $value, 2);
        if (ctype_digit($port)) {
            $value = $host;
        }
    }

    return filter_var($value, FILTER_VALIDATE_IP) !== false ? $value : null;
}

function proxyHeadersTrusted(): bool
{
    $setting = strtolower(trim((string) getenv('DDNS_TRUST_PROXY_HEADERS')));
    if ($setting === '') {
        return true;
    }
    return in_array($setting, ['1', 'true', 'yes', 'on'], true);
}

function requestClientIp(): string
{
    $remoteAddress = validIp((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    if (!proxyHeadersTrusted()) {
        return $remoteAddress ?? '';
    }

    $headers = [
        'HTTP_CF_CONNECTING_IP',
        'HTTP_TRUE_CLIENT_IP',
        'HTTP_CDN_SRC_IP',
        'HTTP_X_CLIENT_IP',
        'HTTP_X_REAL_IP',
        'HTTP_X_FORWARDED_CLIENT_IP',
        'HTTP_X_ORIGINAL_FORWARDED_FOR',
        'HTTP_X_FORWARDED_FOR',
        'HTTP_FORWARDED',
    ];
    $customHeaders = preg_split('/\s*,\s*/', trim((string) getenv('DDNS_CLIENT_IP_HEADERS'))) ?: [];
    foreach (array_reverse($customHeaders) as $customHeader) {
        $customHeader = strtoupper(trim($customHeader));
        if ($customHeader === '') {
            continue;
        }
        $customHeader = preg_replace('/[^A-Z0-9_]/', '_', $customHeader) ?? '';
        if ($customHeader !== '' && !str_starts_with($customHeader, 'HTTP_')) {
            $customHeader = 'HTTP_' . $customHeader;
        }
        if ($customHeader !== '' && !in_array($customHeader, $headers, true)) {
            array_unshift($headers, $customHeader);
        }
    }
    foreach ($headers as $header) {
        $value = trim((string) ($_SERVER[$header] ?? ''));
        if ($value === '') {
            continue;
        }

        if ($header === 'HTTP_FORWARDED') {
            $candidates = [];
            foreach (preg_split('/\s*[,;]\s*/', $value) ?: [] as $part) {
                if (preg_match('/^for\s*=\s*(.+)$/i', $part, $matches)) {
                    $candidates[] = $matches[1];
                }
            }
        } else {
            $candidates = preg_split('/\s*,\s*/', $value) ?: [];
        }
        foreach ($candidates as $candidate) {
            $ip = validIp((string) $candidate);
            if ($ip !== null) {
                return $ip;
            }
        }
    }

    return $remoteAddress ?? '';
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
