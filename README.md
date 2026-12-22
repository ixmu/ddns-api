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
alidns.php                 # 旧版阿里云兼容接口
alidns.rsc                 # 旧版 RouterOS 脚本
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

RouterOS 只需要调用统一接口，成功响应为 JSON 中的 `ok: true`。例如：

```routeros
:local postData "{\"action\":\"update\",\"provider\":\"dnspod\",\"token\":\"账号ID,Token\",\"domain\":\"example.com\",\"record\":\"home\",\"type\":\"A\",\"ip\":\"$currentIp\",\"ttl\":600}"
/tool fetch url="https://example.com/index.php" http-method=post \
    http-header-field="Content-Type: application/json" \
    http-data=$postData check-certificate=yes output=user
```

生产环境建议：

1. 只使用 HTTPS，并限制管理页面的访问来源或加一层 Basic Auth / VPN。
2. 为每家 DNS 服务商创建最小权限凭据，只授权目标域名的解析修改权限。
3. 不要把真实凭据写入仓库、截图、日志或 RouterOS 的公开导出文件。
4. 华为云默认区域是 `cn-north-4`，如果域名 Zone 在其他区域，请修改 `region` 或直接填写 `endpoint`。

原有 `alidns.php` 和 `alidns.rsc` 保留作为旧版阿里云接口/脚本；新部署优先使用 `index.php`，这样前端和三家后端都走同一入口。
