# DDNS Unified Console

一个轻量、无框架的 PHP 统一 DDNS 管理面板和 API，将阿里云 DNS、DNSPod、华为云 DNS 接入同一个前后端入口。它适合家庭宽带、云服务器和 RouterOS 等场景，用于在公网 IP 变化后自动维护域名解析记录。

项目提供浏览器管理页面和 JSON 接口，支持：

- 阿里云 DNS、DNSPod、华为云 DNS
- IPv4 A 记录和 IPv6 AAAA 记录
- DNS 记录不存在时自动创建
- IP 未变化时跳过更新，减少无效 API 请求
- 统一参数校验、错误响应和日志处理
- 每家 DNS 运营商使用独立 provider 适配器，方便继续扩展其他服务商

## 目录结构

统一入口负责前端页面、请求校验和 provider 路由；每家 DNS 运营商的 API 签名与记录更新逻辑位于独立文件，共享 HTTP、JSON、日志和 IP 比较逻辑位于 `lib/common.php`。

```text
index.php
lib/common.php
providers/aliyun.php
providers/dnspod.php
providers/huaweicloud.php
routeros-ddns.rsc          # RouterOS v7 统一 DDNS 脚本
ddns.sh                    # Linux/macOS Shell 客户端
public-ip.php              # 纯文本公网 IP 接口，可过滤 IPIP/花生壳响应
```

新增 DNS 运营商时，只需要在 `providers/` 增加适配器，并在 `index.php` 的 provider 路由中注册它，不需要把不同运营商的签名代码混在统一入口中。

## 部署

服务器需要 PHP 8.1+、cURL 扩展和 HTTPS。将 `index.php` 放到 Web 根目录，访问它即可打开管理页面。

后端接口是同一个地址：

```http
POST /index.php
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

`ip` 省略时，服务端会使用请求来源地址。对于 AAAA 记录，建议由客户端显式传入公网 IPv6，因为服务端的 `REMOTE_ADDR` 可能是反向代理地址。

## RouterOS 调用

`routeros-ddns.rsc` 是完整的 RouterOS v7 脚本，支持阿里云 DNS、DNSPod 和华为云 DNS，以及 A / AAAA 记录。脚本会从指定接口读取地址，校验服务商配置，使用 HTTPS POST 调用统一 `index.php`，并在连续执行时缓存上一次成功的 IP。

使用步骤：

1. 打开脚本顶部的“用户配置”，填写 `apiUrl`、`provider`、域名、记录、接口和对应凭据。
2. 将 `routeros-ddns.rsc` 上传到 RouterOS 的 Files，然后导入到 System > Scripts。
3. 手动执行确认日志正常，再通过 Scheduler 每 5 分钟运行一次。

脚本成功时会在 RouterOS 日志中记录服务端返回的 JSON；失败时会记录服务端错误响应或网络错误。RouterOS 的 HTTPS 证书校验保持开启，生产环境不要改成 `check-certificate=no`。

生产环境建议：

1. 只使用 HTTPS，并限制管理页面的访问来源或加一层 Basic Auth / VPN。
2. 为每家 DNS 服务商创建最小权限凭据，只授权目标域名的解析修改权限。
3. 不要把真实凭据写入仓库、截图、日志或 RouterOS 的公开导出文件。
4. 华为云默认区域是 `cn-north-4`，如果域名 Zone 在其他区域，请修改 `region` 或直接填写 `endpoint`。

`routeros-ddns.rsc` 和 `ddns.sh` 都调用统一 `index.php`，新部署可直接按运行环境选择对应脚本。

## 纯文本公网 IP 接口

`public-ip.php` 可以部署在与客户端直接通信的 PHP 站点上，返回纯文本公网 IP，适合给 Shell 或 RouterOS 使用：

```sh
DDNS_IPV4_URL=https://example.com/public-ip.php
DDNS_IPV6_URL=https://example.com/public-ip.php
```

接口默认返回请求来源地址 `REMOTE_ADDR`：

```http
GET /public-ip.php
```

它也可以代理并过滤 IPIP、花生壳接口中的多余文字：

```http
GET /public-ip.php?source=ipip&family=4
GET /public-ip.php?source=oray&family=4
GET /public-ip.php?source=auto&family=6
```

`source=ipip` 和 `source=oray` 返回的是 PHP 服务器访问上游时使用的公网 IP。RouterOS DDNS 建议使用默认的 `source=client`，这样接口返回的是 RouterOS 请求来源的公网地址。接口必须尽量绕过 CDN 或反向代理，否则 `REMOTE_ADDR` 可能是代理服务器地址。

## Shell 客户端

`ddns.sh` 是 POSIX Shell 脚本，适合 Linux、macOS、NAS 和定时任务。它使用 `curl` 调用统一接口；未设置 `DDNS_IP` 时，会分别通过 `DDNS_IPV4_URL` 或 `DDNS_IPV6_URL` 获取公网地址。

阿里云示例：

```sh
DDNS_API_URL=https://example.com/index.php \
DDNS_PROVIDER=aliyun \
DDNS_DOMAIN=example.com DDNS_RECORD=home DDNS_TYPE=A \
DDNS_ALIYUN_ACCESS_KEY_ID=你的AccessKeyId \
DDNS_ALIYUN_ACCESS_KEY_SECRET=你的AccessKeySecret \
./ddns.sh
```

DNSPod 和华为云分别使用 `DDNS_DNSPOD_TOKEN`、`DDNS_DNSPOD_LINE`，以及 `DDNS_HUAWEI_ACCESS_KEY`、`DDNS_HUAWEI_SECRET_KEY`、`DDNS_HUAWEI_REGION`、`DDNS_HUAWEI_ENDPOINT`。建议把这些变量放在权限为 `600` 的配置文件中，再由 cron 或 systemd 执行脚本。
