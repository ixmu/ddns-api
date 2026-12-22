<?php

declare(strict_types=1);

/**
 * Return a plain-text public IP address for DDNS clients.
 *
 * Default:
 *   GET /public-ip.php
 *   Return the address of the caller (REMOTE_ADDR).
 *
 * Optional upstream proxy modes:
 *   GET /public-ip.php?source=ipip&family=4
 *   GET /public-ip.php?source=oray&family=4
 *
 * The upstream modes return the public address of this PHP server, because
 * IPIP and Oray see the PHP server as the client. Use the default mode for
 * RouterOS or another client that needs its own public address.
 */

const IPIP_URL = 'https://myip.ipip.net';
const ORAY_URL = 'https://ddns.oray.com/checkip';
const CONNECT_TIMEOUT = 8;
const REQUEST_TIMEOUT = 15;

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

function plainError(string $message, int $status = 502): never
{
    http_response_code($status);
    echo $message;
    exit;
}

function requestedFamily(): ?int
{
    $value = strtolower(trim((string) ($_GET['family'] ?? $_GET['type'] ?? '')));

    return match ($value) {
        '4', 'ipv4', 'a' => 4,
        '6', 'ipv6', 'aaaa' => 6,
        '' => null,
        default => plainError('family 只能是 4、6、ipv4 或 ipv6', 400),
    };
}

function validIp(string $ip, ?int $family): bool
{
    if ($family === 4) {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
    }
    if ($family === 6) {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
    }
    return filter_var($ip, FILTER_VALIDATE_IP) !== false;
}

function extractIp(string $body, ?int $family): ?string
{
    // IPIP and Oray include labels around the address. Extract only token-like
    // IP candidates, then let PHP validate the candidate as IPv4 or IPv6.
    preg_match_all('/[0-9A-Fa-f:.]+/', $body, $matches);

    foreach ($matches[0] as $candidate) {
        $candidate = trim($candidate, '.:');
        if ($candidate !== '' && validIp($candidate, $family)) {
            return $candidate;
        }
    }

    return null;
}

function callerIp(?int $family): ?string
{
    $ip = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    return validIp($ip, $family) ? $ip : null;
}

function fetchUpstream(string $url, ?int $family): string
{
    $curl = curl_init($url);
    if ($curl === false) {
        throw new RuntimeException('无法初始化 cURL');
    }

    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => CONNECT_TIMEOUT,
        CURLOPT_TIMEOUT => REQUEST_TIMEOUT,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT => 'DDNS-Unified-Console-IP/1.0',
    ];
    if ($family === 4) {
        $options[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4;
    } elseif ($family === 6) {
        $options[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V6;
    }

    curl_setopt_array($curl, $options);
    $body = curl_exec($curl);
    $error = curl_error($curl);
    $errno = curl_errno($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);

    if ($body === false || $errno !== 0) {
        throw new RuntimeException($error !== '' ? $error : 'cURL error ' . $errno);
    }
    if ($status < 200 || $status >= 300) {
        throw new RuntimeException('上游 HTTP 状态码 ' . $status);
    }

    return (string) $body;
}

function upstreamIp(string $source, ?int $family): ?string
{
    $urls = match ($source) {
        'ipip' => [IPIP_URL],
        'oray' => [ORAY_URL],
        'auto' => [IPIP_URL, ORAY_URL],
        default => plainError('source 只能是 client、ipip、oray 或 auto', 400),
    };

    foreach ($urls as $url) {
        try {
            $ip = extractIp(fetchUpstream($url, $family), $family);
            if ($ip !== null) {
                return $ip;
            }
        } catch (Throwable $exception) {
            error_log('[DDNS] public-ip upstream failed: ' . $url . ' ' . $exception->getMessage());
        }
    }

    return null;
}

$family = requestedFamily();
$source = strtolower(trim((string) ($_GET['source'] ?? 'client')));

if ($source === '' || $source === 'client') {
    $ip = callerIp($family);
} else {
    $ip = upstreamIp($source, $family);
}

if ($ip === null) {
    plainError('无法获取符合要求的 IP 地址');
}

echo $ip . "\n";
