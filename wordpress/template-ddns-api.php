<?php
/*
Template Name: DDNS API 调测
Template Post Type: post, page
*/

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * 浏览器可以访问的 DDNS API 地址。
 *
 * 请填写 URL 路径或完整 URL，不要填写服务器文件系统路径。
 * 例如：/ddns/index.php 或 https://ddns.example.com/index.php
 */
$ddns_index_path = '/ddns/index.php';

get_header();
?>

<div id="content" class="site-content site-small site-roll">
    <div id="primary" class="content-area common">
        <main id="main" class="site-main" role="main">
            <div class="blog-main betip">
                <article id="ddns-api-test" class="post-item-list post post-default ms ddns-api-test">
                    <div class="post-area">
                        <header class="entry-header entry-header-c ddns-hero">
                            <div class="ddns-hero-copy">
                                <span class="ddns-kicker">DDNS API · ONLINE CONSOLE</span>
                                <h1 class="entry-title">DDNS API 调测</h1>
                                <p class="ddns-hero-description">用一个页面管理阿里云 DNS、DNSPod 和华为云 DNS 的 A / AAAA 记录。</p>
                            </div>
                            <div class="ddns-service-state"><span></span> API 在线</div>
                        </header>

                        <div class="entry-content">
                            <div class="ddns-overview">
                                <div class="ddns-overview-item ddns-overview-endpoint">
                                    <span class="ddns-overview-label">API Endpoint</span>
                                    <code><?php echo esc_html( $ddns_index_path ); ?></code>
                                </div>
                                <div class="ddns-overview-item">
                                    <span class="ddns-overview-label">Method</span>
                                    <strong>POST · JSON</strong>
                                </div>
                                <div class="ddns-overview-item">
                                    <span class="ddns-overview-label">Records</span>
                                    <strong>A / AAAA</strong>
                                </div>
                            </div>

                            <div class="ddns-notice">
                                <span class="ddns-notice-icon" aria-hidden="true">✓</span>
                                <p>凭据只用于当前浏览器请求，不会写入 WordPress、浏览器存储或页面日志。生产环境请使用 HTTPS，并为凭据配置最小 DNS 权限。</p>
                            </div>

                            <h2 class="ddns-section-title"><span>01</span> 在线调测</h2>
                            <p class="ddns-section-description">填写 DNS 记录和服务商凭据，提交后查看 API 返回结果。</p>

                            <form id="ddns-api-test-form" action="<?php echo esc_attr( $ddns_index_path ); ?>" method="post" data-endpoint="<?php echo esc_attr( $ddns_index_path ); ?>">
                                <input type="hidden" name="action" value="update">

                                <div class="ddns-form-grid ddns-core-grid">
                                    <p class="ddns-field">
                                        <label for="ddns-provider">DNS 服务商</label>
                                        <select id="ddns-provider" name="provider" required>
                                            <option value="aliyun">阿里云 DNS</option>
                                            <option value="dnspod">DNSPod</option>
                                            <option value="huaweicloud">华为云 DNS</option>
                                        </select>
                                    </p>
                                    <p>
                                        <label for="ddns-type">记录类型</label>
                                        <select id="ddns-type" name="type" required>
                                            <option value="A">A（IPv4）</option>
                                            <option value="AAAA">AAAA（IPv6）</option>
                                        </select>
                                    </p>
                                    <p>
                                        <label for="ddns-domain">主域名</label>
                                        <input id="ddns-domain" name="domain" type="text" placeholder="example.com" autocomplete="off" required>
                                    </p>
                                    <p>
                                        <label for="ddns-record">主机记录</label>
                                        <input id="ddns-record" name="record" type="text" value="@" placeholder="@、www、home" autocomplete="off" required>
                                    </p>
                                    <p>
                                        <label for="ddns-ip">目标 IP</label>
                                        <input id="ddns-ip" name="ip" type="text" placeholder="例如 203.0.113.10 或 2001:db8::10" autocomplete="off">
                                    </p>
                                    <p>
                                        <label for="ddns-ttl">TTL（秒）</label>
                                        <input id="ddns-ttl" name="ttl" type="number" min="1" max="86400" value="600" required>
                                    </p>
                                </div>

                                <div class="ddns-provider-fields is-active" data-provider="aliyun">
                                    <h3>阿里云 DNS 凭据</h3>
                                    <div class="ddns-form-grid">
                                        <p class="ddns-field">
                                            <label for="ddns-aliyun-id">AccessKey ID</label>
                                            <input id="ddns-aliyun-id" name="access_key_id" type="password" autocomplete="new-password">
                                        </p>
                                        <p>
                                            <label for="ddns-aliyun-secret">AccessKey Secret</label>
                                            <input id="ddns-aliyun-secret" name="access_key_secret" type="password" autocomplete="new-password">
                                        </p>
                                    </div>
                                </div>

                                <div class="ddns-provider-fields" data-provider="dnspod">
                                    <h3>DNSPod 凭据</h3>
                                    <div class="ddns-form-grid">
                                        <p class="ddns-field">
                                            <label for="ddns-dnspod-token">Token</label>
                                            <input id="ddns-dnspod-token" name="token" type="password" placeholder="账号ID,API Token" autocomplete="new-password">
                                        </p>
                                        <p>
                                            <label for="ddns-dnspod-line">线路</label>
                                            <input id="ddns-dnspod-line" name="line" type="text" value="默认" autocomplete="off">
                                        </p>
                                    </div>
                                </div>

                                <div class="ddns-provider-fields" data-provider="huaweicloud">
                                    <h3>华为云 DNS 凭据</h3>
                                    <div class="ddns-form-grid">
                                        <p class="ddns-field">
                                            <label for="ddns-huawei-ak">AK</label>
                                            <input id="ddns-huawei-ak" name="access_key" type="password" autocomplete="new-password">
                                        </p>
                                        <p>
                                            <label for="ddns-huawei-sk">SK</label>
                                            <input id="ddns-huawei-sk" name="secret_key" type="password" autocomplete="new-password">
                                        </p>
                                        <p>
                                            <label for="ddns-huawei-region">区域</label>
                                            <input id="ddns-huawei-region" name="region" type="text" value="cn-north-4" autocomplete="off">
                                        </p>
                                        <p>
                                            <label for="ddns-huawei-endpoint">Endpoint（可选）</label>
                                            <input id="ddns-huawei-endpoint" name="endpoint" type="url" placeholder="https://dns.cn-north-4.myhuaweicloud.com" autocomplete="off">
                                        </p>
                                    </div>
                                </div>

                                <div class="ddns-actions">
                                    <button type="submit" class="button ddns-submit-button"><span aria-hidden="true">↗</span> 提交更新请求</button>
                                    <button type="reset" class="button ddns-reset-button">清空表单</button>
                                </div>
                            </form>

                            <div class="ddns-result-wrap">
                                <div class="ddns-result-heading">
                                    <h2 class="ddns-section-title"><span>02</span> 返回结果</h2>
                                    <div id="ddns-api-status" class="ddns-status" role="status" aria-live="polite">等待提交</div>
                                </div>
                                <pre id="ddns-api-result" aria-label="API 返回结果">等待提交请求</pre>
                            </div>

                            <h2 class="ddns-section-title"><span>03</span> 参数说明</h2>
                            <ul>
                                <li><code>domain</code>：完整主域名，例如 <code>example.com</code>。</li>
                                <li><code>record</code>：主机记录，根记录使用 <code>@</code>，也可以使用 <code>www</code> 或 <code>home</code>。</li>
                                <li><code>type</code>：使用 <code>A</code> 更新 IPv4，使用 <code>AAAA</code> 更新 IPv6。</li>
                                <li><code>ip</code>：建议显式填写公网 IP。留空时，API 会尝试使用 API 请求来源地址。</li>
                                <li><code>ttl</code>：取值范围为 1 到 86400 秒，默认值为 600 秒。</li>
                            </ul>

                            <h2 class="ddns-section-title"><span>04</span> curl 调测示例</h2>
                            <p>将示例中的接口地址、域名和凭据替换成实际值。命令行历史可能保存凭据，请按需使用环境变量或权限为 600 的配置文件。</p>
                            <pre><code>curl --request POST \
  --url <?php echo esc_html( $ddns_index_path ); ?> \
  --header "Content-Type: application/json" \
  --data '{
    "action": "update",
    "provider": "aliyun",
    "access_key_id": "你的AccessKeyId",
    "access_key_secret": "你的AccessKeySecret",
    "domain": "example.com",
    "record": "home",
    "type": "A",
    "ip": "203.0.113.10",
    "ttl": 600
  }'
</code></pre>

                            <div class="ddns-footer-tip">
                                <strong>响应说明</strong>
                                <p>成功时会返回 <code>ok: true</code> 和 <code>created</code>、<code>updated</code> 或 <code>unchanged</code> 状态。失败时会返回 <code>ok: false</code> 及错误信息，具体原因可查看 PHP 错误日志。</p>
                            </div>
                        </div>
                    </div>
                </article>
            </div>
        </main>
    </div>
</div>

<style>
.ddns-api-test {
    --ddns-blue: #1677ff;
    --ddns-blue-dark: #0958d9;
    --ddns-ink: #172033;
    --ddns-muted: #6b7280;
    --ddns-border: #e7ebf3;
    --ddns-soft: #f6f8fc;
    --ddns-green: #16a36a;
    max-width: 1120px;
    margin: 28px auto 48px;
    color: var(--ddns-ink);
}

.ddns-api-test .post-area {
    overflow: hidden;
    padding: 0;
    border: 1px solid rgba(22, 119, 255, .10);
    border-radius: 18px;
    background: #fff;
    box-shadow: 0 16px 45px rgba(27, 55, 102, .10);
}

.ddns-api-test .entry-header-c:after {
    display: none;
}

.ddns-api-test .ddns-hero {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 28px;
    min-height: 212px;
    box-sizing: border-box;
    padding: 42px clamp(24px, 5vw, 64px) 38px;
    color: #fff;
    background:
        radial-gradient(circle at 92% 10%, rgba(255, 255, 255, .25), transparent 26%),
        radial-gradient(circle at 12% 100%, rgba(78, 190, 255, .25), transparent 30%),
        linear-gradient(120deg, #0958d9 0%, #1677ff 55%, #36a3ff 100%);
}

.ddns-api-test .ddns-hero-copy {
    max-width: 680px;
}

.ddns-api-test .ddns-kicker {
    display: inline-block;
    margin-bottom: 12px;
    color: rgba(255, 255, 255, .78);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: .16em;
}

.ddns-api-test .entry-title {
    margin: 0;
    color: #fff;
    font-size: clamp(28px, 4vw, 42px);
    font-weight: 800;
    letter-spacing: -.04em;
    line-height: 1.12;
}

.ddns-api-test .ddns-hero-description {
    max-width: 600px;
    margin: 14px 0 0;
    color: rgba(255, 255, 255, .86);
    font-size: 15px;
}

.ddns-api-test .ddns-service-state {
    display: inline-flex;
    align-items: center;
    flex: 0 0 auto;
    gap: 8px;
    padding: 9px 13px;
    border: 1px solid rgba(255, 255, 255, .25);
    border-radius: 999px;
    color: rgba(255, 255, 255, .95);
    background: rgba(255, 255, 255, .13);
    font-size: 13px;
    white-space: nowrap;
}

.ddns-api-test .ddns-service-state span {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #73f5b1;
    box-shadow: 0 0 0 4px rgba(115, 245, 177, .16);
}

.ddns-api-test .entry-content {
    padding: clamp(24px, 5vw, 56px);
}

.ddns-api-test .entry-content > p,
.ddns-api-test .entry-content > ul,
.ddns-api-test .entry-content > pre,
.ddns-api-test .ddns-footer-tip {
    max-width: 880px;
}

.ddns-api-test .ddns-overview {
    display: grid;
    grid-template-columns: minmax(230px, 1.6fr) repeat(2, minmax(130px, 1fr));
    gap: 1px;
    overflow: hidden;
    margin: 0 0 24px;
    border: 1px solid var(--ddns-border);
    border-radius: 13px;
    background: var(--ddns-border);
}

.ddns-api-test .ddns-overview-item {
    min-height: 78px;
    box-sizing: border-box;
    padding: 17px 20px;
    background: #fff;
}

.ddns-api-test .ddns-overview-label {
    display: block;
    margin-bottom: 8px;
    color: #8992a6;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: .12em;
    text-transform: uppercase;
}

.ddns-api-test .ddns-overview-item code {
    display: inline-block;
    overflow: hidden;
    max-width: 100%;
    padding: 4px 8px;
    border-radius: 5px;
    color: var(--ddns-blue-dark);
    background: #edf5ff;
    font-size: 13px;
    text-overflow: ellipsis;
    vertical-align: middle;
    white-space: nowrap;
}

.ddns-api-test .ddns-overview-item strong {
    color: var(--ddns-ink);
    font-size: 14px;
}

.ddns-api-test .ddns-notice {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    margin: 0 0 38px;
    padding: 14px 17px;
    border: 1px solid #d9ecff;
    border-radius: 10px;
    color: #47617c;
    background: #f5faff;
}

.ddns-api-test .ddns-notice-icon {
    display: grid;
    flex: 0 0 22px;
    place-items: center;
    width: 22px;
    height: 22px;
    border-radius: 50%;
    color: #fff;
    background: var(--ddns-blue);
    font-size: 13px;
    font-weight: 700;
}

.ddns-api-test .ddns-notice p {
    margin: 0;
    font-size: 13px;
    line-height: 1.7;
}

.ddns-api-test .ddns-section-title {
    display: flex;
    align-items: center;
    gap: 11px;
    margin: 38px 0 8px;
    color: var(--ddns-ink);
    font-size: 21px;
    font-weight: 800;
    letter-spacing: -.02em;
}

.ddns-api-test .ddns-section-title span {
    display: inline-grid;
    place-items: center;
    width: 28px;
    height: 28px;
    border-radius: 8px;
    color: var(--ddns-blue);
    background: #eaf3ff;
    font-size: 11px;
    letter-spacing: 0;
}

.ddns-api-test .ddns-section-description {
    margin: 0 0 18px;
    color: var(--ddns-muted);
    font-size: 14px;
}

.ddns-api-test #ddns-api-test-form {
    padding: clamp(18px, 3vw, 30px);
    border: 1px solid var(--ddns-border);
    border-radius: 14px;
    background: #fbfcfe;
}

.ddns-api-test .ddns-form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px 20px;
}

.ddns-api-test .ddns-form-grid p,
.ddns-api-test .ddns-field {
    margin: 0;
}

.ddns-api-test label {
    display: block;
    margin: 0 0 7px;
    color: #4d586c;
    font-size: 13px;
    font-weight: 700;
}

.ddns-api-test input,
.ddns-api-test select {
    width: 100%;
    min-height: 46px;
    box-sizing: border-box;
    padding: 10px 13px;
    border: 1px solid #dce2ec;
    border-radius: 8px;
    outline: none;
    color: var(--ddns-ink);
    background: #fff;
    font: inherit;
    transition: border-color .2s ease, box-shadow .2s ease, background .2s ease;
}

.ddns-api-test input::placeholder {
    color: #a9b1bf;
}

.ddns-api-test input:hover,
.ddns-api-test select:hover {
    border-color: #adc8ed;
}

.ddns-api-test input:focus,
.ddns-api-test select:focus {
    border-color: var(--ddns-blue);
    box-shadow: 0 0 0 3px rgba(22, 119, 255, .13);
}

.ddns-api-test .ddns-provider-fields {
    display: none;
    margin: 24px 0 0;
    padding: 21px;
    border: 1px solid #dceaff;
    border-radius: 11px;
    background: #f5f9ff;
}

.ddns-api-test .ddns-provider-fields.is-active {
    display: block;
}

.ddns-api-test .ddns-provider-fields h3 {
    margin: 0 0 16px;
    color: #24558e;
    font-size: 15px;
}

.ddns-api-test .ddns-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 25px;
}

.ddns-api-test .ddns-actions .button {
    min-height: 44px;
    margin: 0;
    padding: 10px 19px;
    border: 1px solid transparent;
    border-radius: 8px;
    cursor: pointer;
    font-size: 14px;
    font-weight: 700;
    line-height: 1.3;
    transition: transform .2s ease, box-shadow .2s ease, background .2s ease;
}

.ddns-api-test .ddns-submit-button {
    color: #fff;
    background: var(--ddns-blue);
    box-shadow: 0 7px 16px rgba(22, 119, 255, .2);
}

.ddns-api-test .ddns-submit-button:hover {
    background: var(--ddns-blue-dark);
    box-shadow: 0 9px 20px rgba(22, 119, 255, .27);
    transform: translateY(-1px);
}

.ddns-api-test .ddns-submit-button:disabled {
    cursor: wait;
    opacity: .65;
    transform: none;
}

.ddns-api-test .ddns-reset-button {
    border-color: #dce2ec !important;
    color: #5d687a;
    background: #fff;
}

.ddns-api-test .ddns-reset-button:hover {
    border-color: #b5c0d2 !important;
    background: #f8fafc;
}

.ddns-api-test .ddns-result-wrap {
    margin-top: 34px;
    padding: 22px;
    border: 1px solid var(--ddns-border);
    border-radius: 14px;
    background: var(--ddns-soft);
}

.ddns-api-test .ddns-result-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
}

.ddns-api-test .ddns-result-heading .ddns-section-title {
    margin: 0 0 15px;
}

.ddns-api-test .ddns-status {
    display: inline-flex;
    align-items: center;
    min-height: 28px;
    padding: 4px 10px;
    border-radius: 999px;
    color: #738096;
    background: #edf0f5;
    font-size: 12px;
    white-space: nowrap;
}

.ddns-api-test .ddns-status.is-loading {
    color: #24558e;
    background: #e4f0ff;
}

.ddns-api-test .ddns-status.is-success {
    color: #087443;
    background: #e5f8ee;
}

.ddns-api-test .ddns-status.is-error {
    color: #b42318;
    background: #fff0ef;
}

.ddns-api-test #ddns-api-result {
    min-height: 108px;
    box-sizing: border-box;
    margin: 0;
    padding: 16px;
    overflow-x: auto;
    border: 1px solid #e3e8f0;
    border-radius: 9px;
    color: #26364e;
    background: #fff;
    font-size: 13px;
    line-height: 1.65;
    white-space: pre-wrap;
}

.ddns-api-test .entry-content > ul {
    padding-left: 20px;
    color: #596579;
    font-size: 14px;
    line-height: 1.9;
}

.ddns-api-test .entry-content > ul code,
.ddns-api-test .ddns-footer-tip code {
    padding: 2px 5px;
    border-radius: 4px;
    color: var(--ddns-blue-dark);
    background: #edf5ff;
    font-size: .9em;
}

.ddns-api-test .entry-content > pre {
    overflow-x: auto;
    padding: 18px;
    border: 1px solid #e4e9f1;
    border-radius: 9px;
    background: #f8fafc;
    font-size: 13px;
    line-height: 1.7;
}

.ddns-api-test .ddns-footer-tip {
    margin-top: 34px;
    padding: 18px 20px;
    border-left: 3px solid var(--ddns-blue);
    color: #5d687a;
    background: #f6f9fd;
    font-size: 13px;
    line-height: 1.8;
}

.ddns-api-test .ddns-footer-tip strong {
    display: block;
    margin-bottom: 5px;
    color: var(--ddns-ink);
    font-size: 14px;
}

.ddns-api-test .ddns-footer-tip p {
    margin: 0;
}

@media (max-width: 760px) {
    .ddns-api-test {
        margin-top: 15px;
        margin-bottom: 25px;
    }

    .ddns-api-test .post-area {
        border-radius: 12px;
    }

    .ddns-api-test .ddns-hero {
        min-height: 0;
        align-items: flex-start;
        flex-direction: column;
        gap: 20px;
        padding-top: 32px;
        padding-bottom: 30px;
    }

    .ddns-api-test .ddns-overview {
        grid-template-columns: 1fr;
    }

    .ddns-api-test .ddns-overview-item {
        min-height: 0;
    }
}

@media (max-width: 560px) {
    .ddns-api-test .entry-content {
        padding: 20px 15px 32px;
    }

    .ddns-api-test .ddns-form-grid {
        grid-template-columns: 1fr;
    }

    .ddns-api-test #ddns-api-test-form,
    .ddns-api-test .ddns-provider-fields,
    .ddns-api-test .ddns-result-wrap {
        padding: 16px;
    }

    .ddns-api-test .ddns-result-heading {
        align-items: flex-start;
        flex-direction: column;
        gap: 6px;
    }

    .ddns-api-test .ddns-actions .button {
        width: 100%;
    }
}
</style>

<script>
(function () {
    const form = document.getElementById("ddns-api-test-form");
    const provider = document.getElementById("ddns-provider");
    const status = document.getElementById("ddns-api-status");
    const result = document.getElementById("ddns-api-result");
    const submitButton = form.querySelector("button[type=submit]");

    function setStatus(message, state) {
        status.textContent = message;
        status.className = "ddns-status" + (state ? " is-" + state : "");
    }

    function switchProvider() {
        form.querySelectorAll(".ddns-provider-fields").forEach(function (element) {
            const active = element.dataset.provider === provider.value;
            element.classList.toggle("is-active", active);
            element.querySelectorAll("input, select, textarea").forEach(function (control) {
                control.disabled = !active;
            });
        });
    }

    provider.addEventListener("change", switchProvider);

    form.addEventListener("reset", function () {
        window.setTimeout(function () {
            switchProvider();
            setStatus("等待提交", "");
            result.textContent = "等待提交请求";
        }, 0);
    });

    form.addEventListener("submit", async function (event) {
        event.preventDefault();
        submitButton.disabled = true;
        setStatus("正在请求…", "loading");
        result.textContent = "请求处理中，请稍候…";

        const payload = Object.fromEntries(new FormData(form).entries());
        Object.keys(payload).forEach(function (key) {
            if (payload[key] === "") {
                delete payload[key];
            }
        });
        payload.action = "update";

        try {
            const response = await fetch(form.dataset.endpoint, {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "Accept": "application/json"
                },
                credentials: "same-origin",
                body: JSON.stringify(payload)
            });
            const text = await response.text();
            let formatted = text;
            try {
                formatted = JSON.stringify(JSON.parse(text), null, 2);
            } catch (error) {
                // 保留非 JSON 响应，便于定位 Web 服务器错误页面。
            }
            result.textContent = formatted;
            setStatus(response.ok ? "请求完成" : "请求失败 · HTTP " + response.status, response.ok ? "success" : "error");
        } catch (error) {
            setStatus("请求失败", "error");
            result.textContent = "请检查接口地址、HTTPS、同源策略和 Web 服务器日志。";
        } finally {
            submitButton.disabled = false;
        }
    });

    switchProvider();
}());
</script>

<?php get_footer(); ?>
