##########################################
## RouterOS v7 + Aliyun DNS DDNS
##
## 一个脚本同时支持 IPv4 A 和 IPv6 AAAA。
## 只读取指定 WAN 接口上的地址，然后通过 HTTPS POST 提交给 api.php。
## 不使用 REMOTE_ADDR、CDN 头或访问者的 IPv4/IPv6 来判断地址。
##########################################

# ================= 用户配置 =================

# 后端 API 地址。请改成自己的 HTTPS 地址。
:local apiUrl "https://www.example.com/ddns/api.php"

# A 或 AAAA。IPv4 和 IPv6 分别运行时，只改这个值即可。
:local recordType "A"

# 阿里云 DNS 中的主域名，例如 example.com
:local domain "example.com"

# 主机记录。根域名使用 @，例如 home、nas、@。
:local record "home"

# 读取地址的 RouterOS 接口，例如 pppoe-out1、ether1、vlan20。
:local wanInterface "pppoe-out1"

# 阿里云 RAM 用户的 AccessKey。建议只授予 DNS 记录权限。
:local accessKeyId ""
:local accessKeySecret ""

# TTL，单位秒。
:local ttl "600"

# ================= 以下无需修改 =================

:local currentIp ""

# 从 RouterOS 本地接口读取 IPv4 公网地址。
:if ($recordType = "A") do={
    :foreach id in=[/ip/address/find where interface=$wanInterface] do={
        :if ($currentIp = "") do={
            :local disabled [/ip/address/get $id disabled]
            :local invalid [/ip/address/get $id invalid]
            :if (($disabled = false) && ($invalid = false)) do={
                :local value [/ip/address/get $id address]
                :local slash [:find $value "/"]
                :if ($slash != nil) do={
                    :set value [:pick $value 0 $slash]
                }
                :local address [:toip $value]

                # 仅接受可用于公网 DNS 的 IPv4，排除特殊、私网、CGNAT、组播和保留地址。
                :if (!(($address in 0.0.0.0/8) || ($address in 10.0.0.0/8) || ($address in 100.64.0.0/10) || ($address in 127.0.0.0/8) || ($address in 169.254.0.0/16) || ($address in 172.16.0.0/12) || ($address in 192.0.0.0/24) || ($address in 192.0.2.0/24) || ($address in 192.88.99.0/24) || ($address in 192.168.0.0/16) || ($address in 198.18.0.0/15) || ($address in 198.51.100.0/24) || ($address in 203.0.113.0/24) || ($address in 224.0.0.0/4) || ($address in 240.0.0.0/4))) do={
                    :set currentIp $value
                }
            }
        }
    }
}

# 从 RouterOS 本地接口读取 IPv6 global 地址。
# 使用 RouterOS 的 global 属性，而不是根据访问者或字符串前缀猜测地址类型。
:if ($recordType = "AAAA") do={
    :foreach id in=[/ipv6/address/find where interface=$wanInterface] do={
        :if ($currentIp = "") do={
            :local disabled [/ipv6/address/get $id disabled]
            :local invalid [/ipv6/address/get $id invalid]
            :local deprecated [/ipv6/address/get $id deprecated]
            :local isGlobal [/ipv6/address/get $id global]
            :if (($disabled = false) && ($invalid = false) && ($deprecated = false) && ($isGlobal = true)) do={
                :local value [/ipv6/address/get $id address]
                :local slash [:find $value "/"]
                :if ($slash != nil) do={
                    :set value [:pick $value 0 $slash]
                }
                :local address [:toip6 $value]

                # global 属性排除大多数非公网地址；这里继续排除明确不能用于公网 AAAA 的网段。
                :if (!(($address in ::/128) || ($address in ::1/128) || ($address in fc00::/7) || ($address in fe80::/10) || ($address in ff00::/8) || ($address in fec0::/10) || ($address in 2001:2::/48) || ($address in 2001:10::/28) || ($address in 2001:db8::/32))) do={
                    :set currentIp $value
                }
            }
        }
    }
}

:if (($recordType != "A") && ($recordType != "AAAA")) do={
    :log error "DDNS: recordType 只能是 A 或 AAAA"
    :error "DDNS: invalid recordType"
}

:if ($currentIp = "") do={
    :log error ("DDNS: 接口 " . $wanInterface . " 没有可用的 " . $recordType . " 公网地址")
    :error "DDNS: no public address"
}

# URL 编码 POST 字段，尤其要处理 IPv6 的冒号和 AccessKey Secret 中的特殊字符。
:local encode do={
    :return [:convert $1 to=url]
}

:local postData ("domain=" . [$encode $domain] . "&record=" . [$encode $record] . "&type=" . [$encode $recordType] . "&ip=" . [$encode $currentIp] . "&ttl=" . [$encode $ttl] . "&access_key_id=" . [$encode $accessKeyId] . "&access_key_secret=" . [$encode $accessKeySecret])

:do {
    # 固定写 yes，兼容 RouterOS 7 的 check-certificate 参数类型。
    :local result [/tool/fetch url=$apiUrl http-method=post http-header-field="Content-Type: application/x-www-form-urlencoded" http-data=$postData check-certificate=yes output=user as-value]
    :local body ($result->"data")

    :if ([:find $body "\"ok\":true"] = nil) do={
        :log error ("DDNS: 更新失败，服务端返回：" . $body)
        :error "DDNS: update failed"
    }

    :log info ("DDNS: " . $recordType . " " . $currentIp . "，" . $body)
} on-error={
    :log error "DDNS: 请求 Aliyun DDNS API 失败，请检查 URL、证书、网络和 POST 参数"
    :error "DDNS: request failed"
}
