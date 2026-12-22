# DDNS Unified Console - RouterOS v7
#
# 使用说明：
# 1. 修改“用户配置”中的 API 地址、服务商、域名、记录和凭据。
# 2. 将本文件导入 RouterOS 的 Files，再复制到 System > Scripts 中执行。
# 3. 建议通过 Scheduler 每 5 分钟执行一次。
# 4. 脚本使用接口地址作为当前 IP；IPv6 会自动排除链路本地、回环、ULA 和组播地址。
#
# 支持的 provider：aliyun、dnspod、huaweicloud
# 支持的 type：A、AAAA
#
# 统一接口返回 JSON，例如：
# {"ok":true,"message":"记录更新成功：home.example.com → 203.0.113.10", ...}

# ============================================================
# 用户配置
# ============================================================

:local apiUrl "https://www.ixmu.net/ddns/api.php"
# HTTPS 证书校验。这里必须是字符串 yes/no，不能写成布尔值 true/false。
# 生产环境保持 "yes"；仅排查证书/CA 问题时临时改为 "no"。
:local checkCertificate "yes"
:local provider "aliyun"
:local domain "example.com"
:local record "home"
:local dnsType "A"
:local ttl "600"

# 从哪个接口读取地址。PPPoE、DHCP 或 VLAN 接口都可以填写接口名。
:local ipvFourInterface "pppoe-out1"
:local ipvSixInterface "pppoe-out1"

# 阿里云 DNS
:local aliyunAccessKeyId ""
:local aliyunAccessKeySecret ""

# DNSPod。Token 格式为“账号ID,API Token”。line 留空时使用服务端默认线路。
:local dnspodToken ""
:local dnspodLine ""

# 华为云 DNS
:local huaweiAccessKey ""
:local huaweiSecretKey ""
:local huaweiRegion "cn-north-4"
:local huaweiEndpoint ""

# ============================================================
# 基础检查
# ============================================================

:if (($provider != "aliyun") && ($provider != "dnspod") && ($provider != "huaweicloud")) do={
    :log error ("DDNS：provider 配置错误：" . $provider)
    :error "DDNS provider 配置错误"
}

:if (($dnsType != "A") && ($dnsType != "AAAA")) do={
    :log error ("DDNS：记录类型配置错误，只支持 A 或 AAAA：" . $dnsType)
    :error "DDNS type 配置错误"
}

:if (($apiUrl = "") || ($domain = "") || ($record = "")) do={
    :log error "DDNS：apiUrl、domain 和 record 不能为空"
    :error "DDNS 基础配置不完整"
}

:if (($checkCertificate != "yes") && ($checkCertificate != "no")) do={
    :log error ("DDNS：checkCertificate 只能填写 yes 或 no，当前值：" . $checkCertificate)
    :error "DDNS checkCertificate 配置错误"
}

:local field do={
    :return ($1 . "=" . [:convert $2 to=url])
}

# ============================================================
# 获取当前 IPv4 / IPv6 地址
# ============================================================

:local currentIp ""

:if ($dnsType = "A") do={
    :foreach addressId in=[/ip/address/find where interface=$ipvFourInterface] do={
        :if ($currentIp = "") do={
            :local disabled [/ip/address/get $addressId disabled]
            :local invalid [/ip/address/get $addressId invalid]
            :if (($disabled = false) && ($invalid = false)) do={
                :local addressWithPrefix [/ip/address/get $addressId address]
                :local slashPosition [:find $addressWithPrefix "/"]
                :if ($slashPosition != nil) do={
                    :set currentIp [:pick $addressWithPrefix 0 $slashPosition]
                } else={
                    :set currentIp $addressWithPrefix
                }
            }
        }
    }
}

:if ($dnsType = "AAAA") do={
    :foreach addressId in=[/ipv6/address/find where interface=$ipvSixInterface] do={
        :if ($currentIp = "") do={
            :local disabled [/ipv6/address/get $addressId disabled]
            :local invalid [/ipv6/address/get $addressId invalid]
            :if (($disabled = false) && ($invalid = false)) do={
                :local candidate [/ipv6/address/get $addressId address]
                :local slashPosition [:find $candidate "/"]
                :if ($slashPosition != nil) do={
                    :set candidate [:pick $candidate 0 $slashPosition]
                }

                :local lowerCandidate [:convert $candidate transform=lc]
                :local prefix2 [:pick $lowerCandidate 0 2]
                :if (($lowerCandidate != "::1") && ($prefix2 != "fe") && ($prefix2 != "fc") && ($prefix2 != "fd") && ($prefix2 != "ff") && ([:len $candidate] > 0)) do={
                    :set currentIp $candidate
                }
            }
        }
    }
}

:if ($currentIp = "") do={
    :log error ("DDNS：接口没有可用的 " . $dnsType . " 地址")
    :error "DDNS 获取当前 IP 失败"
}

# ============================================================
# 组装统一接口请求
# ============================================================

:local postData ([$field "action" "update"] . "&" . [$field "provider" $provider] . "&" . [$field "domain" $domain] . "&" . [$field "record" $record] . "&" . [$field "type" $dnsType] . "&" . [$field "ip" $currentIp] . "&" . [$field "ttl" $ttl])

:if ($provider = "aliyun") do={
    :if (($aliyunAccessKeyId = "") || ($aliyunAccessKeySecret = "")) do={
        :log error "DDNS：阿里云 AccessKey 配置不完整"
        :error "DDNS 阿里云凭据不完整"
    }
    :set postData ($postData . "&" . [$field "access_key_id" $aliyunAccessKeyId] . "&" . [$field "access_key_secret" $aliyunAccessKeySecret])
}

:if ($provider = "dnspod") do={
    :if ($dnspodToken = "") do={
        :log error "DDNS：DNSPod Token 不能为空"
        :error "DDNS DNSPod 凭据不完整"
    }
    :set postData ($postData . "&" . [$field "token" $dnspodToken])
    :if ($dnspodLine != "") do={
        :set postData ($postData . "&" . [$field "line" $dnspodLine])
    }
}

:if ($provider = "huaweicloud") do={
    :if (($huaweiAccessKey = "") || ($huaweiSecretKey = "")) do={
        :log error "DDNS：华为云 AK/SK 配置不完整"
        :error "DDNS 华为云凭据不完整"
    }
    :set postData ($postData . "&" . [$field "access_key" $huaweiAccessKey] . "&" . [$field "secret_key" $huaweiSecretKey] . "&" . [$field "region" $huaweiRegion])
    :if ($huaweiEndpoint != "") do={
        :set postData ($postData . "&" . [$field "endpoint" $huaweiEndpoint])
    }
}

# 同一脚本连续运行时，IP 没变则跳过请求；更换域名、记录或服务商后会自动失效。
:global unifiedDdnsLastKey
:global unifiedDdnsLastIp
:local cacheKey ($apiUrl . "|" . $provider . "|" . $domain . "|" . $record . "|" . $dnsType)

:if (($unifiedDdnsLastKey = $cacheKey) && ($unifiedDdnsLastIp = $currentIp)) do={
    :log info ("DDNS：" . $record . "." . $domain . " 的 " . $dnsType . " 地址没有变化，跳过请求：" . $currentIp)
    :return
}

# ============================================================
# 发送请求并处理 JSON 响应
# ============================================================

:local fetchResult
:local fetchError ""
:local fetchFailed false

:onerror fetchError in={
    # 这里必须使用 yes/no 字面量，不能把布尔变量直接传给 check-certificate。
    :if ($checkCertificate = "yes") do={
        :set fetchResult [/tool/fetch url=$apiUrl http-method=post http-header-field="Content-Type: application/x-www-form-urlencoded" http-data=$postData check-certificate=yes output=user as-value]
    } else={
        :set fetchResult [/tool/fetch url=$apiUrl http-method=post http-header-field="Content-Type: application/x-www-form-urlencoded" http-data=$postData check-certificate=no output=user as-value]
    }
} do={
    :set fetchFailed true
    :log error ("DDNS：请求统一接口失败：" . $fetchError . "；URL=" . $apiUrl . "；check-certificate=" . $checkCertificate)
}

:if ($fetchFailed) do={
    :error ("DDNS 请求失败：" . $fetchError)
}

:local fetchStatus ($fetchResult->"status")
:local responseData ($fetchResult->"data")

:if ($fetchStatus != "finished") do={
    :log error ("DDNS：HTTP 请求未完成，status=" . $fetchStatus)
    :error "DDNS HTTP 请求未完成"
}

# api.php 的成功响应固定包含 \"ok\":true。
:if ([:find $responseData "\"ok\":true"] = nil) do={
    :log error ("DDNS：服务端返回失败：" . $responseData)
    :error "DDNS 服务端更新失败"
}

:set unifiedDdnsLastKey $cacheKey
:set unifiedDdnsLastIp $currentIp
:log info ("DDNS：" . $responseData)
