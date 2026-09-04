<?php

declare(strict_types=1);

/**
 * AliDNS DDNS API
 * Version: 2.0
 * PHP: 8.1+
 *
 * 功能：
 *   自动创建或更新阿里云 DNS 的 A、AAAA 记录。
 *   接口仅接受 POST 请求。
 *
 * ============================================================
 * POST 参数
 * ============================================================
 *
 * id
 *   必选，阿里云 AccessKeyId。
 *
 * secret
 *   必选，阿里云 AccessKeySecret。
 *
 * record
 *   必选，主机记录。
 *   示例：www、vpn、@、*
 *
 * domain
 *   必选，主域名。
 *   示例：example.com
 *
 * ip
 *   可选，需要解析到的 IP 地址。
 *   未设置时，默认使用请求来源 IP（REMOTE_ADDR）。
 *
 * type
 *   可选，记录类型，可选值为 A 或 AAAA。
 *   默认值为 A。
 *
 * ============================================================
 * 请求示例
 * ============================================================
 *
 * IPv4：
 *
 *   curl -X POST 'https://example.com/alidns.php' \
 *     --data-urlencode 'id=AccessKeyId' \
 *     --data-urlencode 'secret=AccessKeySecret' \
 *     --data-urlencode 'domain=example.com' \
 *     --data-urlencode 'record=www' \
 *     --data-urlencode 'type=A' \
 *     --data-urlencode 'ip=1.1.1.1'
 *
 * IPv6：
 *
 *   curl -X POST 'https://example.com/alidns.php' \
 *     --data-urlencode 'id=AccessKeyId' \
 *     --data-urlencode 'secret=AccessKeySecret' \
 *     --data-urlencode 'domain=example.com' \
 *     --data-urlencode 'record=www' \
 *     --data-urlencode 'type=AAAA' \
 *     --data-urlencode 'ip=2409::1'
 *
 * ============================================================
 * 返回格式
 * ============================================================
 *
 *   状态码：0 —— A记录更新成功>1.1.1.1
 *   状态码：0 —— AAAA记录无变化，DDNS无需更新
 *   状态码：1 —— DDNS记录查询失败，请查看服务器日志
 *   状态码：2 —— 请求失败，缺少必选参数：id
 *
 * 状态码说明：
 *
 *   0  创建成功、更新成功或记录值无变化
 *   1  AccessKey、网络或阿里云 API 调用失败
 *   2  请求方法错误或参数不合法
 *
 * ============================================================
 * 安全说明
 * ============================================================
 *
 * - 请通过 HTTPS 调用；
 * - 建议使用最小 AliDNS 权限的 RAM AccessKey；
 * - PHP 和阿里云 API 的详细错误只写入服务器日志；
 * - 客户端只会收到本次操作状态和安全提示。
 */


/* ============================================================
 * PHP 错误与 HTTP 响应设置
 * ============================================================ */

// PHP 内部错误只写入服务器日志，不显示给客户端。
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');


/* ============================================================
 * 日志与响应函数
 * ============================================================ */

/**
 * 将详细信息写入服务器 PHP error_log。
 */
function logResult(string $message): void
{
    error_log(
        '[AliDNS] '
        . date('Y-m-d H:i:s')
        . ' - '
        . $message
    );
}

/**
 * 向客户端返回单行执行结果。
 *
 * 示例：
 * 状态码：0 —— AAAA记录无变化，DDNS无需更新
 */
function sendResponse(
    string $code,
    string $message
): never {
    echo "状态码：{$code} —— {$message}\n";
    exit;
}

/**
 * 将安全的操作结果写入日志并返回客户端。
 */
function finish(
    string $code,
    string $message
): never {
    logResult($message);
    sendResponse($code, $message);
}

/**
 * API 失败时返回安全提示。
 *
 * API 详细错误已经写入服务器日志，不返回客户端。
 */
function failApi(string $message): never
{
    sendResponse('1', $message);
}


/* ============================================================
 * 阿里云 API 签名函数
 * ============================================================ */

/**
 * 阿里云签名使用的特殊 URL 编码。
 */
function percentEncode(string $value): string
{
    return str_replace(
        ['+', '*', '%7E'],
        ['%20', '%2A', '~'],
        urlencode($value)
    );
}

/**
 * 生成请求随机数。
 */
function generateNonce(): string
{
    try {
        return bin2hex(random_bytes(16));
    } catch (Throwable $exception) {
        return str_replace(
            '.',
            '',
            uniqid('', true)
        );
    }
}

/**
 * 生成阿里云 API 签名。
 */
function aliyunSign(
    array $parameters,
    string $accessKeySecret
): string {
    ksort($parameters);

    $canonicalizedQueryString = '';

    foreach ($parameters as $key => $value) {
        $canonicalizedQueryString .=
            '&'
            . percentEncode((string) $key)
            . '='
            . percentEncode((string) $value);
    }

    $stringToBeSigned =
        'POST&%2F&'
        . percentEncode(
            substr($canonicalizedQueryString, 1)
        );

    return base64_encode(
        hash_hmac(
            'sha1',
            $stringToBeSigned,
            $accessKeySecret . '&',
            true
        )
    );
}

/**
 * 构造阿里云 DNS API 请求地址。
 */
function buildApiUrl(
    string $accessKeyId,
    string $accessKeySecret,
    array $requestParameters
): string {
    $publicParameters = [
        'Format'           => 'JSON',
        'Version'          => '2015-01-09',
        'AccessKeyId'      => $accessKeyId,
        'SignatureMethod'  => 'HMAC-SHA1',
        'Timestamp'        => gmdate('Y-m-d\TH:i:s\Z'),
        'SignatureVersion' => '1.0',
        'SignatureNonce'   => generateNonce(),
    ];

    $parameters = array_merge(
        $publicParameters,
        $requestParameters
    );

    $parameters['Signature'] = aliyunSign(
        $parameters,
        $accessKeySecret
    );

    return 'https://alidns.aliyuncs.com/?'
        . http_build_query(
            $parameters,
            '',
            '&',
            PHP_QUERY_RFC3986
        );
}


/* ============================================================
 * HTTPS 请求函数
 * ============================================================ */

/**
 * 向阿里云 API 发送 HTTPS POST 请求。
 *
 * @return array{body:string,httpCode:int}|null
 */
function sslPost(string $url): ?array
{
    $curl = curl_init();

    if ($curl === false) {
        logResult('内部错误：无法初始化cURL');
        return null;
    }

    curl_setopt_array(
        $curl,
        [
            CURLOPT_URL            => $url,
            CURLOPT_POST           => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_HEADER         => false,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERAGENT      => 'AliDNS-DDNS-PHP/2.0',
        ]
    );

    $response = curl_exec($curl);
    $curlNumber = curl_errno($curl);
    $curlError = curl_error($curl);

    $httpCode = (int) curl_getinfo(
        $curl,
        CURLINFO_HTTP_CODE
    );

    curl_close($curl);

    if ($response === false || $curlNumber !== 0) {
        logResult(
            '阿里云API网络请求失败'
            . " cURL={$curlNumber}"
            . " Error={$curlError}"
        );

        return null;
    }

    if ($response === '') {
        logResult(
            "阿里云API返回空响应 HTTP={$httpCode}"
        );

        return null;
    }

    /*
     * 非 2xx 响应也返回正文。
     * 阿里云通常会在错误正文中提供 Code、Message、RequestId。
     */
    return [
        'body'     => (string) $response,
        'httpCode' => $httpCode,
    ];
}


/* ============================================================
 * 阿里云 API 错误处理
 * ============================================================ */

/**
 * 判断是否属于 AccessKey、签名或权限错误。
 */
function isAccessKeyError(string $code): bool
{
    $keywords = [
        'AccessKey',
        'Signature',
        'Forbidden',
        'Unauthorized',
        'Authentication',
        'InvalidSecurityToken',
    ];

    foreach ($keywords as $keyword) {
        if (stripos($code, $keyword) !== false) {
            return true;
        }
    }

    return false;
}

/**
 * 将阿里云 API 详细错误写入服务器日志。
 */
function logApiError(
    string $action,
    string $code,
    string $message,
    string $requestId,
    int $httpCode
): void {
    if (isAccessKeyError($code)) {
        logResult(
            'AccessKey错误'
            . " Action={$action}"
            . " HTTP={$httpCode}"
            . " Code={$code}"
            . " Message={$message}"
            . " RequestId={$requestId}"
        );

        return;
    }

    logResult(
        '阿里云API调用失败'
        . " Action={$action}"
        . " HTTP={$httpCode}"
        . " Code={$code}"
        . " Message={$message}"
        . " RequestId={$requestId}"
    );
}

/**
 * 调用阿里云 DNS API。
 *
 * 成功返回解析后的数组；
 * 失败返回 null，并将详细错误写入服务器日志。
 */
function requestAliDns(
    string $accessKeyId,
    string $accessKeySecret,
    array $parameters,
    string $action
): ?array {
    $url = buildApiUrl(
        $accessKeyId,
        $accessKeySecret,
        $parameters
    );

    $response = sslPost($url);

    if ($response === null) {
        return null;
    }

    $body = $response['body'];
    $httpCode = $response['httpCode'];

    try {
        $data = json_decode(
            $body,
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    } catch (JsonException $exception) {
        logResult(
            '阿里云API返回的JSON无效'
            . " Action={$action}"
            . " HTTP={$httpCode}"
            . ' Error='
            . $exception->getMessage()
        );

        return null;
    }

    if (!is_array($data)) {
        logResult(
            '阿里云API返回的数据结构不合法'
            . " Action={$action}"
            . " HTTP={$httpCode}"
        );

        return null;
    }

    if (isset($data['Code'])) {
        logApiError(
            $action,
            (string) $data['Code'],
            (string) ($data['Message'] ?? 'N/A'),
            (string) ($data['RequestId'] ?? 'N/A'),
            $httpCode
        );

        return null;
    }

    if ($httpCode < 200 || $httpCode >= 300) {
        logResult(
            '阿里云API HTTP状态异常'
            . " Action={$action}"
            . " HTTP={$httpCode}"
            . ' RequestId='
            . (string) ($data['RequestId'] ?? 'N/A')
        );

        return null;
    }

    return $data;
}


/* ============================================================
 * 检查请求方法
 * ============================================================ */

$requestMethod = strtoupper(
    (string) ($_SERVER['REQUEST_METHOD'] ?? '')
);

if ($requestMethod !== 'POST') {
    http_response_code(405);
    header('Allow: POST');

    finish(
        '2',
        '请求失败，接口只接受POST请求'
    );
}


/* ============================================================
 * 读取并检查 POST 参数
 * ============================================================ */

$request = $_POST;

if (!is_array($request) || $request === []) {
    finish(
        '2',
        '请求失败，没有设置POST参数'
    );
}

$requiredParameters = [
    'id',
    'secret',
    'record',
    'domain',
];

$missingParameters = [];

foreach ($requiredParameters as $parameter) {
    if (
        !isset($request[$parameter])
        || !is_string($request[$parameter])
        || trim($request[$parameter]) === ''
    ) {
        $missingParameters[] = $parameter;
    }
}

if ($missingParameters !== []) {
    finish(
        '2',
        '请求失败，缺少必选参数：'
        . implode('、', $missingParameters)
    );
}


/* ============================================================
 * 检查可选参数类型
 * ============================================================ */

if (
    isset($request['ip'])
    && !is_string($request['ip'])
) {
    finish(
        '2',
        '请求失败，ip参数类型不合法'
    );
}

if (
    isset($request['type'])
    && !is_string($request['type'])
) {
    finish(
        '2',
        '请求失败，type参数类型不合法'
    );
}


/* ============================================================
 * 标准化参数
 * ============================================================ */

$accessKeyId = trim($request['id']);
$accessKeySecret = trim($request['secret']);

$record = strtolower(
    trim($request['record'])
);

$domain = strtolower(
    trim(
        $request['domain'],
        " \t\n\r\0\x0B."
    )
);

$type = strtoupper(
    trim($request['type'] ?? 'A')
);

$ip = isset($request['ip'])
    ? trim($request['ip'])
    : trim(
        (string) ($_SERVER['REMOTE_ADDR'] ?? '')
    );


/* ============================================================
 * 参数长度检查
 * ============================================================ */

if (
    strlen($accessKeyId) > 128
    || strlen($accessKeySecret) > 256
) {
    finish(
        '2',
        '请求失败，AccessKey参数长度不合法'
    );
}

if (strlen($domain) > 253) {
    finish(
        '2',
        '请求失败，域名长度不能超过253个字符'
    );
}

if (strlen($record) > 253) {
    finish(
        '2',
        '请求失败，主机记录长度不能超过253个字符'
    );
}


/* ============================================================
 * 检查记录类型
 * ============================================================ */

if (!in_array($type, ['A', 'AAAA'], true)) {
    finish(
        '2',
        '请求失败，type只支持A或AAAA'
    );
}


/* ============================================================
 * 检查域名格式
 * ============================================================ */

/*
 * 支持普通 ASCII 域名和 Punycode 域名。
 * 中文域名需要先转换为 Punycode。
 */
$domainPattern =
    '/^(?=.{1,253}$)'
    . '(?:'
    . '[a-z0-9]'
    . '(?:[a-z0-9-]{0,61}[a-z0-9])?'
    . '\.'
    . ')+'
    . '[a-z0-9]'
    . '(?:[a-z0-9-]{0,61}[a-z0-9])?'
    . '$/i';

if (!preg_match($domainPattern, $domain)) {
    finish(
        '2',
        '请求失败，domain域名格式不合法'
    );
}


/* ============================================================
 * 检查主机记录格式
 * ============================================================ */

/*
 * 支持：
 *
 * @
 * www
 * vpn
 * *
 * test.home
 * *.home
 */
$recordPattern =
    '/^(?:'
    . '@'
    . '|'
    . '(?:\*|[a-z0-9_-]+)'
    . '(?:\.[a-z0-9_-]+)*'
    . ')$/i';

if (!preg_match($recordPattern, $record)) {
    finish(
        '2',
        '请求失败，record主机记录格式不合法'
    );
}


/* ============================================================
 * 检查 IP 地址格式
 * ============================================================ */

if (
    $type === 'A'
    && !filter_var(
        $ip,
        FILTER_VALIDATE_IP,
        FILTER_FLAG_IPV4
    )
) {
    finish(
        '2',
        'A记录更新失败，IP地址格式错误'
    );
}

if (
    $type === 'AAAA'
    && !filter_var(
        $ip,
        FILTER_VALIDATE_IP,
        FILTER_FLAG_IPV6
    )
) {
    finish(
        '2',
        'AAAA记录更新失败，IP地址格式错误'
    );
}


/* ============================================================
 * 查询现有 DNS 记录
 * ============================================================ */

$searchParameters = [
    'Action'     => 'DescribeDomainRecords',
    'DomainName' => $domain,
    'PageSize'   => '500',
    'RRKeyWord'  => $record,
    'Type'       => $type,
];

$searchData = requestAliDns(
    $accessKeyId,
    $accessKeySecret,
    $searchParameters,
    'DescribeDomainRecords'
);

if ($searchData === null) {
    failApi(
        'DDNS记录查询失败，请查看服务器日志'
    );
}


/* ============================================================
 * 精确匹配主机记录和类型
 * ============================================================ */

$recordId = null;
$currentRecord = [];

$records =
    $searchData['DomainRecords']['Record']
    ?? [];

if (is_array($records)) {
    foreach ($records as $item) {
        if (!is_array($item)) {
            continue;
        }

        $itemRecord = (string) (
            $item['RR']
            ?? ''
        );

        $itemType = strtoupper(
            (string) (
                $item['Type']
                ?? ''
            )
        );

        /*
         * RRKeyWord 是关键词查询，因此还需要精确匹配 RR 和 Type。
         */
        if (
            strcasecmp($itemRecord, $record) === 0
            && $itemType === $type
        ) {
            $candidateRecordId = (string) (
                $item['RecordId']
                ?? ''
            );

            if ($candidateRecordId !== '') {
                $recordId = $candidateRecordId;
                $currentRecord = $item;
                break;
            }
        }
    }
}


/* ============================================================
 * 记录不存在：创建记录
 * ============================================================ */

if ($recordId === null) {
    $addParameters = [
        'Action'     => 'AddDomainRecord',
        'DomainName' => $domain,
        'RR'         => $record,
        'Type'       => $type,
        'Value'      => $ip,
        'TTL'        => '600',
    ];

    $addData = requestAliDns(
        $accessKeyId,
        $accessKeySecret,
        $addParameters,
        'AddDomainRecord'
    );

    if ($addData === null) {
        failApi(
            "{$type}记录创建失败，请查看服务器日志"
        );
    }

    if (empty($addData['RecordId'])) {
        logResult(
            '阿里云API创建记录未返回RecordId'
            . " Record={$record}.{$domain}"
            . " Type={$type}"
        );

        failApi(
            "{$type}记录创建失败，请查看服务器日志"
        );
    }

    finish(
        '0',
        "{$type}记录创建成功>{$ip}"
    );
}


/* ============================================================
 * 比较当前记录值
 * ============================================================ */

$currentIp = (string) (
    $currentRecord['Value']
    ?? ''
);

/*
 * IPv6 可能存在不同但等价的文本格式。
 * 使用 inet_pton() 转成二进制后比较，避免重复更新。
 */
$currentIpBinary = @inet_pton($currentIp);
$targetIpBinary = @inet_pton($ip);

$ipUnchanged =
    $currentIp === $ip
    || (
        $currentIpBinary !== false
        && $targetIpBinary !== false
        && $currentIpBinary === $targetIpBinary
    );


/* ============================================================
 * 记录值无变化
 * ============================================================ */

if ($ipUnchanged) {
    finish(
        '0',
        "{$type}记录无变化，DDNS无需更新"
    );
}


/* ============================================================
 * 更新 DNS 记录
 * ============================================================ */

$updateParameters = [
    'Action'   => 'UpdateDomainRecord',
    'RecordId' => $recordId,
    'RR'       => $record,
    'Type'     => $type,
    'Value'    => $ip,
    'TTL'      => '600',
];

$updateData = requestAliDns(
    $accessKeyId,
    $accessKeySecret,
    $updateParameters,
    'UpdateDomainRecord'
);

if ($updateData === null) {
    failApi(
        "{$type}记录更新失败，请查看服务器日志"
    );
}

if (empty($updateData['RecordId'])) {
    logResult(
        '阿里云API更新记录未返回RecordId'
        . " Record={$record}.{$domain}"
        . " Type={$type}"
    );

    failApi(
        "{$type}记录更新失败，请查看服务器日志"
    );
}

finish(
    '0',
    "{$type}记录更新成功>{$ip}"
);