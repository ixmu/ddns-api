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
                        <header class="entry-header entry-header-c">
                            <h1 class="entry-title">DDNS API 调测</h1>
                        </header>

                        <div class="entry-content">
                            <p>此页面用于调测统一 DDNS API，支持阿里云 DNS、DNSPod 和华为云 DNS 的 A / AAAA 记录更新。</p>

                            <h2>接口地址</h2>
                            <p>当前接口地址：</p>
                            <pre><code><?php echo esc_html( $ddns_index_path ); ?></code></pre>
                            <p>接口使用 <code>POST</code> 请求，提交 JSON 或表单数据。<code>GET</code> 请求只返回纯文本请求日志。</p>

                            <h2>在线调测</h2>
                            <p>填写记录和服务商凭据后提交。凭据只用于当前浏览器请求，不会写入 WordPress、浏览器存储或页面日志。生产环境请使用 HTTPS，并为凭据配置最小 DNS 权限。</p>

                            <form id="ddns-api-test-form" action="<?php echo esc_attr( $ddns_index_path ); ?>" method="post" data-endpoint="<?php echo esc_attr( $ddns_index_path ); ?>">
                                <input type="hidden" name="action" value="update">

                                <div class="ddns-form-grid">
                                    <p>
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
                                        <p>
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
                                        <p>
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
                                        <p>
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

                                <p>
                                    <button type="submit" class="button">提交更新请求</button>
                                    <button type="reset" class="button">清空表单</button>
                                </p>
                            </form>

                            <div id="ddns-api-status" role="status" aria-live="polite"></div>
                            <pre id="ddns-api-result" aria-label="API 返回结果">等待提交请求</pre>

                            <h2>参数说明</h2>
                            <ul>
                                <li><code>domain</code>：完整主域名，例如 <code>example.com</code>。</li>
                                <li><code>record</code>：主机记录，根记录使用 <code>@</code>，也可以使用 <code>www</code> 或 <code>home</code>。</li>
                                <li><code>type</code>：使用 <code>A</code> 更新 IPv4，使用 <code>AAAA</code> 更新 IPv6。</li>
                                <li><code>ip</code>：建议显式填写公网 IP。留空时，API 会尝试使用 API 请求来源地址。</li>
                                <li><code>ttl</code>：取值范围为 1 到 86400 秒，默认值为 600 秒。</li>
                            </ul>

                            <h2>curl 调测示例</h2>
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

                            <h2>返回结果</h2>
                            <p>成功时会返回 <code>ok: true</code> 和 <code>created</code>、<code>updated</code> 或 <code>unchanged</code> 状态。失败时会返回 <code>ok: false</code> 及错误信息，具体原因可查看 PHP 错误日志。</p>
                        </div>
                    </div>
                </article>
            </div>
        </main>
    </div>
</div>

<style>
.ddns-api-test .ddns-form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 1.5rem;
}

.ddns-api-test .ddns-form-grid p {
    margin-top: 0;
}

.ddns-api-test label {
    display: block;
    margin-bottom: 0.35rem;
}

.ddns-api-test input,
.ddns-api-test select {
    width: 100%;
    box-sizing: border-box;
}

.ddns-api-test .ddns-provider-fields {
    display: none;
    margin: 1.5rem 0;
}

.ddns-api-test .ddns-provider-fields.is-active {
    display: block;
}

.ddns-api-test #ddns-api-status {
    min-height: 1.5em;
    margin-top: 1rem;
}

.ddns-api-test #ddns-api-result {
    min-height: 5rem;
    white-space: pre-wrap;
    overflow-x: auto;
}

@media (max-width: 640px) {
    .ddns-api-test .ddns-form-grid {
        grid-template-columns: 1fr;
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

    function switchProvider() {
        form.querySelectorAll(".ddns-provider-fields").forEach(function (element) {
            element.classList.toggle("is-active", element.dataset.provider === provider.value);
        });
    }

    provider.addEventListener("change", switchProvider);

    form.addEventListener("reset", function () {
        window.setTimeout(function () {
            switchProvider();
            status.textContent = "";
            result.textContent = "等待提交请求";
        }, 0);
    });

    form.addEventListener("submit", async function (event) {
        event.preventDefault();
        submitButton.disabled = true;
        status.textContent = "正在请求 DDNS API…";
        result.textContent = "";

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
            status.textContent = response.ok ? "请求完成" : "请求失败，HTTP " + response.status;
        } catch (error) {
            status.textContent = "请求失败：" + error.message;
            result.textContent = "请检查接口地址、HTTPS、同源策略和 Web 服务器日志。";
        } finally {
            submitButton.disabled = false;
        }
    });

    switchProvider();
}());
</script>

<?php get_footer(); ?>
