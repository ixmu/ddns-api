# DDNS Unified Console

一个轻量、无框架的 PHP 统一 DDNS API，将阿里云 DNS、DNSPod、华为云 DNS 接入同一个后端入口。它适合家庭宽带、云服务器和 RouterOS 等场景，用于在公网 IP 变化后自动维护域名解析记录。前端测试页面可以使用 WordPress 模板或其他客户端自行编写。

项目提供 JSON 接口，GET 请求输出请求日志，POST 请求执行 DNS 更新，支持：

- 阿里云 DNS、DNSPod、华为云 DNS
- IPv4 A 记录和 IPv6 AAAA 记录
- DNS 记录不存在时自动创建
- IP 未变化时跳过更新，减少无效 API 请求
- 统一参数校验、错误响应和日志处理
- 每家 DNS 运营商使用独立 provider 适配器，方便继续扩展其他服务商

## 目录结构

统一入口负责请求校验和 provider 路由；每家 DNS 运营商的 API 签名与记录更新逻辑位于独立文件，共享 HTTP、JSON、日志和 IP 比较逻辑位于 `lib/common.php`。

```text
api.php
lib/common.php
providers/aliyun.php
providers/dnspod.php
providers/huaweicloud.php
routeros-ddns.rsc          # RouterOS v7 统一 DDNS 脚本
ddns.sh                    # Linux/macOS Shell 客户端
wordpress/template-ddns-api.php  # WordPress DDNS API 调测页面模板
```

新增 DNS 运营商时，只需要在 `providers/` 增加适配器，并在 `api.php` 的 provider 路由中注册它，不需要把不同运营商的签名代码混在统一入口中。

## 部署

服务器需要 PHP 8.1+、cURL 扩展和 HTTPS。将 `api.php` 放到 Web 根目录。GET 请求仅输出纯文本请求日志，DDNS 更新通过 POST API 完成。使用独立的 `api.php` 文件名可以避开 WordPress 伪静态对 `index.php` 的特殊处理。

后端接口是同一个地址：

```http
POST /api.php
Content-Type: application/json
```

阿里云示例：

```json
{
  "action": "update",
  "provider": "aliyun",
  "access_key_id": "你的AccessKeyId",
  "access_key_secret": "你的AccessKeySecret",
  "domain": "example.com",
  "record": "home",
  "type": "A",
  "ip": "203.0.113.10",
  "ttl": 600
}
```

DNSPod 示例：

```json
{
  "action": "update",
  "provider": "dnspod",
  "token": "登录账号ID,API Token",
  "domain": "example.com",
  "record": "home",
  "type": "AAAA",
  "ip": "2001:db8::10",
  "ttl": 600,
  "line": "默认"
}
```

华为云示例：

```json
{
  "action": "update",
  "provider": "huaweicloud",
  "access_key": "你的AK",
  "secret_key": "你的SK",
  "region": "cn-north-4",
  "domain": "example.com",
  "record": "home",
  "type": "A",
  "ip": "203.0.113.10",
  "ttl": 600
}
```

`ip` 省略时，服务端会使用请求来源地址。服务端会优先读取常见 CDN / 反向代理头（`CF-Connecting-IP`、`True-Client-IP`、`X-Real-IP`、`X-Forwarded-For` 等），日志中的 `remote_addr` 是识别出的客户端地址，`proxy_addr` 是 PHP 直接看到的代理地址。对于 AAAA 记录，建议由客户端显式传入公网 IPv6，因为 CDN 或反向代理可能不会转发 IPv6 客户端地址。

默认信任这些转发头，适合 API 只通过 CDN 或可信反向代理访问的部署。程序也支持 `CDN-Src-IP`，以及通过 `DDNS_CLIENT_IP_HEADERS` 增加自定义头，例如 `DDNS_CLIENT_IP_HEADERS=True-IP,Client-IP`。如果源站可以被公网直接访问，建议在 Web 服务器限制源站访问，或设置 `DDNS_TRUST_PROXY_HEADERS=0`，改为只使用 PHP 的 `REMOTE_ADDR`，避免客户端伪造转发头。

## RouterOS 调用

`routeros-ddns.rsc` 是完整的 RouterOS v7 脚本，支持阿里云 DNS、DNSPod 和华为云 DNS，以及 A / AAAA 记录。脚本会从指定接口读取地址，校验服务商配置，使用 HTTPS POST 调用统一 `api.php`，并在连续执行时缓存上一次成功的 IP。

使用步骤：

1. 打开脚本顶部的“用户配置”，填写 `apiUrl`、`provider`、域名、记录、接口和对应凭据。
2. 将 `routeros-ddns.rsc` 上传到 RouterOS 的 Files，然后导入到 System > Scripts。
3. 手动执行确认日志正常，再通过 Scheduler 每 5 分钟运行一次。

如果 Winbox 提示 `expected closing brace`，先在 RouterOS 终端使用导入干运行检查脚本语法，不会修改配置：

```routeros
/import routeros-ddns.rsc verbose=yes dry-run
```

也可以先用最小请求确认 HTTPS 与接口可达：

```routeros
/tool/fetch url="https://www.ixmu.net/ddns/api.php" check-certificate=no output=user
```

脚本成功时会在 RouterOS 日志中记录服务端返回的 JSON；失败时会记录 RouterOS 原始错误、请求 URL 和证书校验状态。顶部的 `checkCertificate` 必须填写带引号的字符串 `"yes"` 或 `"no"`，不能填写布尔值 `true` 或 `false`，否则 `/tool/fetch` 会提示 `input does not match any value of check-certificate`。生产环境保持 `"yes"`；仅在排查证书/CA 问题时临时改为 `"no"`，确认原因后恢复为 `"yes"`。

如果 Winbox 只显示“DDNS 请求失败”，请先查看 `Log` 中同一时间的 `DDNS：请求统一接口失败：...` 记录。也可以在 RouterOS 终端直接测试接口：

```routeros
/tool fetch url="https://你的域名/api.php" \
    http-method=post \
    http-header-field="Content-Type: application/x-www-form-urlencoded" \
    http-data="action=update&provider=aliyun&domain=example.com&record=home&type=A&ip=203.0.113.10&ttl=600" \
    check-certificate=no output=user
```

如果 `check-certificate=no` 可以成功，而 `yes` 失败，通常是 RouterOS 缺少服务器证书链对应的根证书、系统时间不正确，或服务器/CDN 的证书链与设备不兼容。此时应修复证书链、导入正确 CA 或校准时间，不建议长期关闭校验。如果两种模式都失败，检查 `apiUrl` 是否是可从路由器访问的完整 HTTPS 地址（不要填写服务器文件系统路径或 WordPress 调测页面地址），以及 DNS、默认路由和防火墙。

生产环境建议：

1. 只使用 HTTPS，并限制 API 的访问来源或加一层 Basic Auth / VPN。
2. 为每家 DNS 服务商创建最小权限凭据，只授权目标域名的解析修改权限。
3. 不要把真实凭据写入仓库、截图、日志或 RouterOS 的公开导出文件。
4. 华为云默认区域是 `cn-north-4`，如果域名 Zone 在其他区域，请修改 `region` 或直接填写 `endpoint`。

`routeros-ddns.rsc` 和 `ddns.sh` 都调用统一 `api.php`，新部署可直接按运行环境选择对应脚本。

## WordPress 调测页面

仓库提供 `wordpress/template-ddns-api.php`，这是一个 WordPress 页面模板，用于在网站主题中调测 DDNS API。模板沿用 `www.ixmu.net` 主题常见的 `site-content`、`content-area`、`site-main`、`blog-main` 和 `entry-content` 结构，并保留主题的页头和页脚。

安装步骤：

1. 将 `wordpress/template-ddns-api.php` 复制到当前 WordPress 主题目录。
2. 打开模板顶部的 `$ddns_index_path`，改成浏览器可访问的 DDNS API 地址，例如 `/ddns/api.php`。这里填写 URL 路径或完整 URL，不要填写服务器文件系统路径。
3. 在 WordPress 后台新建页面，在“页面属性”中选择“DDNS API 调测”模板并发布。
4. 通过页面表单选择阿里云 DNS、DNSPod 或华为云 DNS，填写参数后提交测试。

调测页面使用浏览器直接向 API 发送 JSON POST 请求，凭据不会写入 WordPress 或浏览器存储。跨域部署时需要在 API 服务器配置允许该页面来源的 CORS；同域或同源路径部署无需额外配置。生产环境应使用 HTTPS，并为 DNS 凭据设置最小权限。

## 公网 IP 获取

项目不自建公网 IP 中转接口。Shell 客户端默认调用 IPIP 的公共查询服务：

- IPv4 默认使用 `https://myip.ipip.net/json`
- IPv6 默认使用 `https://myip.ipip.net/json`

IPIP 接口返回 JSON，Shell 客户端会提取 `data.ip` 字段；同时兼容返回纯文本 IP、`当前 IP：...` 和 `Current IP Address: ...` 的服务响应。这样可以直接替换为其他服务，不需要把地理位置等多余内容提交给 DDNS API。

如果当前网络访问某个服务不稳定，可以通过环境变量替换：

```sh
DDNS_IPV4_URL=https://api.ipify.org
DDNS_IPV6_URL=https://api64.ipify.org
```

IPv6 查询要求运行 `ddns.sh` 的主机具备 IPv6 出站能力。RouterOS 脚本的 AAAA 记录直接读取指定接口上的全球 IPv6 地址，不依赖 PHP 服务器支持 IPv6。

公共 IP 服务返回的是发起请求时观察到的出口地址。使用 NAT 或 CGNAT 时，查询到的 IPv4 不代表设备具备公网入站能力。

## Shell 客户端

`ddns.sh` 是 POSIX Shell 脚本，适合 Linux、macOS、NAS 和定时任务。它使用 `curl` 调用统一接口；未设置 `DDNS_IP` 时，会分别通过 `DDNS_IPV4_URL` 或 `DDNS_IPV6_URL` 获取公网地址，并从 IPIP JSON 或其他常见响应格式中提取纯 IP。

阿里云示例：

```sh
DDNS_API_URL=https://example.com/api.php \
DDNS_PROVIDER=aliyun \
DDNS_DOMAIN=example.com DDNS_RECORD=home DDNS_TYPE=A \
DDNS_ALIYUN_ACCESS_KEY_ID=你的AccessKeyId \
DDNS_ALIYUN_ACCESS_KEY_SECRET=你的AccessKeySecret \
./ddns.sh
```

DNSPod 和华为云分别使用 `DDNS_DNSPOD_TOKEN`、`DDNS_DNSPOD_LINE`，以及 `DDNS_HUAWEI_ACCESS_KEY`、`DDNS_HUAWEI_SECRET_KEY`、`DDNS_HUAWEI_REGION`、`DDNS_HUAWEI_ENDPOINT`。建议把这些变量放在权限为 `600` 的配置文件中，再由 cron 或 systemd 执行脚本。
