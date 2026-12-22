<?php

declare(strict_types=1);

/**
 * DDNS Unified Console
 * PHP 8.1+, requires cURL.
 *
 * GET  /index.php              browser console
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
        $ip = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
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

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    try {
        $input = requestPayload();
        if (stringField($input, 'action', 'update') !== 'update') {
            fail('暂只支持 update 操作');
        }
        $result = updateRecord($input);
        jsonResponse(true, $result['message'], $result);
    } catch (RuntimeException $exception) {
        appLog($exception->getMessage());
        jsonResponse(false, $exception->getMessage(), [], 502);
    } catch (Throwable $exception) {
        appLog('未处理异常', ['error' => $exception->getMessage()]);
        jsonResponse(false, '服务器内部错误，请查看日志', [], 500);
    }
}

header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars(APP_NAME, ENT_QUOTES, 'UTF-8') ?></title>
<style>
:root { color-scheme: dark; --bg: #0d1117; --panel: #161b22; --line: #30363d; --text: #e6edf3; --muted: #8b949e; --accent: #58a6ff; --success: #3fb950; --danger: #f85149; }
* { box-sizing: border-box; }
body { margin: 0; min-height: 100vh; background: radial-gradient(circle at 20% 0%, #172554 0, transparent 36rem), var(--bg); color: var(--text); font: 15px/1.5 system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; }
main { width: min(940px, calc(100% - 32px)); margin: 0 auto; padding: 48px 0 64px; }
.hero { margin-bottom: 28px; }
h1 { margin: 0 0 8px; font-size: clamp(28px, 5vw, 42px); letter-spacing: -.04em; }
.hero p { margin: 0; color: var(--muted); }
.card { background: rgba(22, 27, 34, .92); border: 1px solid var(--line); border-radius: 16px; padding: 24px; box-shadow: 0 18px 50px rgba(0,0,0,.22); }
.grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; }
.full { grid-column: 1 / -1; }
label { display: grid; gap: 7px; color: var(--muted); font-size: 13px; font-weight: 600; }
input, select { width: 100%; border: 1px solid var(--line); border-radius: 9px; padding: 11px 12px; color: var(--text); background: #0d1117; font: inherit; outline: none; }
input:focus, select:focus { border-color: var(--accent); box-shadow: 0 0 0 3px rgba(88,166,255,.15); }
small { color: var(--muted); font-weight: 400; }
.provider-fields { display: none; grid-column: 1 / -1; padding: 16px; border: 1px dashed var(--line); border-radius: 12px; background: rgba(13,17,23,.55); }
.provider-fields.active { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; }
.actions { display: flex; gap: 12px; align-items: center; margin-top: 22px; }
button { border: 0; border-radius: 9px; padding: 11px 18px; color: #fff; background: #238636; font: inherit; font-weight: 700; cursor: pointer; }
button:hover { background: #2ea043; } button:disabled { opacity: .6; cursor: wait; }
.status { min-height: 24px; color: var(--muted); } .status.success { color: var(--success); } .status.error { color: var(--danger); }
.note { margin-top: 20px; color: var(--muted); font-size: 13px; }
@media (max-width: 680px) { main { width: min(100% - 20px, 940px); padding-top: 28px; } .grid, .provider-fields.active { grid-template-columns: 1fr; } .full { grid-column: auto; } .card { padding: 18px; } }
</style>
</head>
<body>
<main>
  <header class="hero">
    <h1>DDNS 统一管理</h1>
    <p>一个页面更新阿里云 DNS、DNSPod 和华为云 DNS 的 A / AAAA 记录。</p>
  </header>
  <section class="card">
    <form id="ddns-form">
      <div class="grid">
        <label>DNS 服务商
          <select name="provider" id="provider">
            <option value="aliyun">阿里云 DNS</option>
            <option value="dnspod">DNSPod</option>
            <option value="huaweicloud">华为云 DNS</option>
          </select>
        </label>
        <label>记录类型
          <select name="type"><option>A</option><option>AAAA</option></select>
        </label>
        <label>主域名 <small>例如 example.com</small>
          <input name="domain" required placeholder="example.com" autocomplete="off">
        </label>
        <label>主机记录 <small>@、www、home</small>
          <input name="record" required value="@" autocomplete="off">
        </label>
        <label>目标 IP <small>留空则使用请求来源 IP</small>
          <input name="ip" placeholder="自动获取" autocomplete="off">
        </label>
        <label>TTL（秒）
          <input name="ttl" type="number" min="1" max="86400" value="600">
        </label>

        <div class="provider-fields active" data-provider="aliyun">
          <label>AccessKey ID<input name="access_key_id" type="password" autocomplete="off"></label>
          <label>AccessKey Secret<input name="access_key_secret" type="password" autocomplete="off"></label>
        </div>
        <div class="provider-fields" data-provider="dnspod">
          <label>API Token / login_token<input name="token" type="password" autocomplete="off"></label>
          <label>线路 <small>通常填写默认</small><input name="line" value="默认" autocomplete="off"></label>
        </div>
        <div class="provider-fields" data-provider="huaweicloud">
          <label>AK<input name="access_key" type="password" autocomplete="off"></label>
          <label>SK<input name="secret_key" type="password" autocomplete="off"></label>
          <label>Region <small>例如 cn-north-4</small><input name="region" value="cn-north-4" autocomplete="off"></label>
          <label>Endpoint <small>留空自动拼接区域</small><input name="endpoint" placeholder="https://dns.cn-north-4.myhuaweicloud.com" autocomplete="off"></label>
        </div>
      </div>
      <div class="actions"><button id="submit" type="submit">更新 DNS 记录</button><span id="status" class="status" role="status"></span></div>
    </form>
    <p class="note">凭据只在本次请求中提交给当前服务器，不会保存到服务端文件或浏览器 localStorage。生产环境请启用 HTTPS，并给凭据配置最小 DNS 权限。</p>
  </section>
</main>
<script>
const provider = document.querySelector('#provider');
const form = document.querySelector('#ddns-form');
const status = document.querySelector('#status');
const submit = document.querySelector('#submit');
function switchProvider() {
  document.querySelectorAll('.provider-fields').forEach((el) => {
    el.classList.toggle('active', el.dataset.provider === provider.value);
  });
}
provider.addEventListener('change', switchProvider);
form.addEventListener('submit', async (event) => {
  event.preventDefault();
  status.className = 'status'; status.textContent = '正在请求 DNS 服务…'; submit.disabled = true;
  const data = Object.fromEntries(new FormData(form).entries()); data.action = 'update';
  try {
    const response = await fetch(location.href, { method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(data) });
    const result = await response.json();
    status.textContent = result.message || '请求完成';
    status.className = 'status ' + (result.ok ? 'success' : 'error');
  } catch (error) {
    status.textContent = '请求失败：' + error.message; status.className = 'status error';
  } finally { submit.disabled = false; }
});
</script>
</body>
</html>
