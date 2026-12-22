# DDNS API - RouterOS v7
# 修改下面的配置后，复制到 System > Scripts 执行。
# 支持：aliyun、dnspod、huaweicloud；A、AAAA

# ---------------- 用户配置 ----------------
:local apiUrl "https://www.ixmu.net/ddns/api.php"
:local provider "aliyun"
:local domain "example.com"
:local record "home"
:local dnsType "A"
:local ttl "600"
:local wanInterface "pppoe-out1"

# 阿里云
:local aliyunAccessKeyId ""
:local aliyunAccessKeySecret ""

# DNSPod：账号ID,API Token
:local dnspodToken ""
:local dnspodLine ""

# 华为云
:local huaweiAccessKey ""
:local huaweiSecretKey ""
:local huaweiRegion "cn-north-4"
:local huaweiEndpoint ""

# ---------------- 获取地址 ----------------
:local currentIp ""

:if ($dnsType = "A") do={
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
                :set currentIp $value
            }
        }
    }
}

:if ($dnsType = "AAAA") do={
    :foreach id in=[/ipv6/address/find where interface=$wanInterface] do={
        :if ($currentIp = "") do={
            :local disabled [/ipv6/address/get $id disabled]
            :local invalid [/ipv6/address/get $id invalid]
            :if (($disabled = false) && ($invalid = false)) do={
                :local value [/ipv6/address/get $id address]
                :local slash [:find $value "/"]
                :if ($slash != nil) do={
                    :set value [:pick $value 0 $slash]
                }
                :local lower [:convert $value transform=lc]
                :local prefix [:pick $lower 0 2]
                :if (($value != "::1") && ($prefix != "fe") && ($prefix != "fc") && ($prefix != "fd") && ($prefix != "ff")) do={
                    :set currentIp $value
                }
            }
        }
    }
}

:if ($currentIp = "") do={
    :log error ("DDNS：没有找到 " . $dnsType . " 地址")
    :error "DDNS 获取 IP 失败"
}

# ---------------- 组装 POST ----------------
:local field do={
    :return ($1 . "=" . [:convert $2 to=url])
}

:local data ([$field "action" "update"] . "&" . [$field "provider" $provider] . "&" . [$field "domain" $domain] . "&" . [$field "record" $record] . "&" . [$field "type" $dnsType] . "&" . [$field "ip" $currentIp] . "&" . [$field "ttl" $ttl])

:if ($provider = "aliyun") do={
    :set data ($data . "&" . [$field "access_key_id" $aliyunAccessKeyId] . "&" . [$field "access_key_secret" $aliyunAccessKeySecret])
}

:if ($provider = "dnspod") do={
    :set data ($data . "&" . [$field "token" $dnspodToken])
    :if ($dnspodLine != "") do={
        :set data ($data . "&" . [$field "line" $dnspodLine])
    }
}

:if ($provider = "huaweicloud") do={
    :set data ($data . "&" . [$field "access_key" $huaweiAccessKey] . "&" . [$field "secret_key" $huaweiSecretKey] . "&" . [$field "region" $huaweiRegion])
    :if ($huaweiEndpoint != "") do={
        :set data ($data . "&" . [$field "endpoint" $huaweiEndpoint])
    }
}

# ---------------- 发送请求 ----------------
# 这里直接使用 yes，避免变量被 RouterOS 转成 true。
:local response [/tool/fetch url=$apiUrl http-method=post http-header-field="Content-Type: application/x-www-form-urlencoded" http-data=$data check-certificate=yes output=user as-value]
:local body ($response->"data")

:if ([:find $body "\"ok\":true"] = nil) do={
    :log error ("DDNS：服务端返回失败：" . $body)
    :error "DDNS 更新失败"
}

:log info ("DDNS：" . $body)
