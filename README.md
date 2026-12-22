# RouterOS Aliyun DNS DDNS

一个只面向阿里云云解析 DNS 的轻量 DDNS 项目，解决 RouterOS 路由器 IPv4 和 IPv6 地址变化后的 DNS 记录更新。

项目由一个 PHP API 和一个 RouterOS v7 脚本组成：

- `routeros-ddns.rsc`：从指定 WAN 接口读取本地 IPv4 或 IPv6 地址。
- `api.php`：接收脚本通过 HTTPS POST 提交的地址，调用阿里云 DNS API 更新记录。

脚本把实际地址放在 `ip` POST 字段中。后端不会使用 `REMOTE_ADDR`、`X-Forwarded-For`、CDN 头，也不会根据访问者使用 IPv4 还是 IPv6 来决定更新内容。

## 支持范围

- IPv4 `A` 记录
- IPv6 `AAAA` 记录
- 阿里云 DNS `DescribeDomainRecords`、`AddDomainRecord`、`UpdateDomainRecord`
- 已有记录的 IP 未变化时跳过更新
- 记录不存在时自动创建默认线路记录
- RouterOS v7
- PHP 8.1+，需要 cURL 扩展

## 目录

```text
api.php               # PHP 后端 API
routeros-ddns.rsc     # RouterOS v7 DDNS 脚本
README.md
```

## 部署 API

将 `api.php` 放到 HTTPS 网站目录。例如网站访问地址为：

```text
https://ddns.example.com/ddns/api.php
```

PHP 环境需要启用 cURL：

```sh
php -m | grep -i '^curl$'
php -l api.php
```

接口只接受 `POST`。直接用浏览器访问会返回 `405`，这是正常行为。

## 创建阿里云权限

建议创建专用 RAM 用户和 AccessKey，只授予目标域名的云解析 DNS 记录查询、添加和更新权限。至少需要：

- `alidns:DescribeDomainRecords`
- `alidns:AddDomainRecord`
- `alidns:UpdateDomainRecord`

不要在仓库中提交真实的 AccessKey。

## 配置 RouterOS

打开 `routeros-ddns.rsc` 顶部的用户配置区，填写：

```routeros
:local apiUrl "https://ddns.example.com/ddns/api.php"
:local recordType "A"
:local domain "example.com"
:local record "home"
:local wanInterface "pppoe-out1"
:local accessKeyId "你的 AccessKey ID"
:local accessKeySecret "你的 AccessKey Secret"
:local ttl "600"
```

### IPv4

设置：

```routeros
:local recordType "A"
```

脚本只会从 `/ip address` 中读取 `wanInterface` 对应接口的地址，并排除特殊、私网、链路本地、回环、CGNAT、组播和保留地址。

### IPv6

设置：

```routeros
:local recordType "AAAA"
```

脚本只会从 `/ipv6 address` 中读取指定接口上处于 `global`、未过期且未失效状态的地址，并排除 loopback、link-local、ULA、site-local、文档保留段和 multicast 地址。脚本不会读取访问者的 IPv6，也不会依赖 CDN 是否支持 IPv6。

### RouterOS 接入

1. 在 RouterOS `System → Scripts` 中创建脚本并粘贴 `routeros-ddns.rsc` 内容。
2. 先手动执行一次，查看 `Log` 中的 `DDNS:` 日志。
3. 确认成功后，在 `System → Scheduler` 中按需设置周期，例如每 5 分钟执行一次。

如果需要同时维护 IPv4 和 IPv6，可以创建两个脚本副本：一个将 `recordType` 设为 `A`，另一个设为 `AAAA`，分别配置对应的 WAN 接口和记录名。

## POST 示例

```sh
curl --fail-with-body -X POST 'https://ddns.example.com/ddns/api.php' \
  -H 'Content-Type: application/x-www-form-urlencoded' \
  --data-urlencode 'domain=example.com' \
  --data-urlencode 'record=home' \
  --data-urlencode 'type=A' \
  --data-urlencode 'ip=203.0.113.10' \
  --data-urlencode 'ttl=600' \
  --data-urlencode 'access_key_id=你的AccessKeyId' \
  --data-urlencode 'access_key_secret=你的AccessKeySecret'
```

成功响应示例：

```json
{"ok":true,"message":"DDNS 更新完成","type":"A","ip":"203.0.113.10","action":"updated"}
```

`action` 的值为：

- `created`：记录不存在，已创建
- `updated`：记录值已变化，已更新
- `unchanged`：记录值相同，没有调用更新操作

## IPv4 使用 CGNAT 时

如果 RouterOS WAN 接口上的 IPv4 是 `100.64.0.0/10`、`10.0.0.0/8`、`172.16.0.0/12` 或 `192.168.0.0/16` 等非公网地址，脚本会停止并写入错误日志。此时路由器本地没有真实公网 IPv4，不能把接口地址准确写入公网 DNS；应先处理上游光猫、桥接、拨号或运营商网络问题。

## 设计来源

脚本结构参考了 [vibbow/routeros-ddns-script](https://github.com/vibbow/routeros-ddns-script) 的 RouterOS 接口取址和“地址变化后更新 DNS”思路，并按本项目需求收敛为只支持阿里云 DNS、单个脚本同时处理 A/AAAA 的版本。
