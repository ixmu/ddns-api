# ============================================================
# AliDNS DDNS 更新脚本
# RouterOS v7
#
# dnsType:
#   A     更新IPv4记录
#   AAAA  更新IPv6记录
#
# API响应示例：
#   状态码：0 —— A记录更新成功>1.1.1.1
#   状态码：0 —— AAAA记录无变化，DDNS无需更新
# ============================================================

# 阿里云AccessKey
:local id "新的AccessKeyId"
:local secret "新的AccessKeySecret"

# 域名设置
:local domain "77bx.com"
:local record "www"

# 记录类型：只能填写A或者AAAA
:local dnsType "AAAA"

# IPv4和IPv6所在的接口
:local ipv4Interface "pppoe-out1"
:local ipv6Interface "pppoe-out1"

# DDNS接口地址
:local apiUrl "https://api.77bx.com/alidns/"

# 保存当前获取到的IP
:local currentIp ""

# ============================================================
# 检查记录类型
# ============================================================

:if (($dnsType != "A") && ($dnsType != "AAAA")) do={
    :log error ("AliDNS：记录类型配置错误，只支持A或AAAA，当前值=" . $dnsType)
    :error "AliDNS记录类型错误"
}

# ============================================================
# 获取IPv4地址
# ============================================================

:if ($dnsType = "A") do={

    :local ipv4Ids [/ip address find where interface=$ipv4Interface]

    :if ([:len $ipv4Ids] = 0) do={
        :log error ("AliDNS：接口没有IPv4地址，接口=" . $ipv4Interface)
        :error "没有可用IPv4地址"
    }

    :foreach addressId in=$ipv4Ids do={

        :if ([:len $currentIp] = 0) do={

            :local disabled [/ip address get $addressId disabled]
            :local invalid [/ip address get $addressId invalid]

            :if (($disabled = false) && ($invalid = false)) do={

                :local addressWithPrefix [/ip address get $addressId address]
                :local slashPosition [:find $addressWithPrefix "/"]

                :if ($slashPosition != nil) do={
                    :set currentIp [:pick $addressWithPrefix 0 $slashPosition]
                } else={
                    :set currentIp $addressWithPrefix
                }
            }
        }
    }

    :if ([:len $currentIp] = 0) do={
        :log error ("AliDNS：接口没有有效IPv4地址，接口=" . $ipv4Interface)
        :error "获取IPv4地址失败"
    }
}

# ============================================================
# 获取IPv6地址
# ============================================================

:if ($dnsType = "AAAA") do={

    :local ipv6Ids [/ipv6 address find where interface=$ipv6Interface]

    :if ([:len $ipv6Ids] = 0) do={
        :log error ("AliDNS：接口没有IPv6地址，接口=" . $ipv6Interface)
        :error "没有可用IPv6地址"
    }

    :foreach addressId in=$ipv6Ids do={

        :if ([:len $currentIp] = 0) do={

            :local disabled [/ipv6 address get $addressId disabled]
            :local invalid [/ipv6 address get $addressId invalid]

            :if (($disabled = false) && ($invalid = false)) do={

                :local candidate [/ipv6 address get $addressId address]
                :local slashPosition [:find $candidate "/"]

                :if ($slashPosition != nil) do={
                    :set candidate [:pick $candidate 0 $slashPosition]
                }

                # 排除链路本地地址fe80::/10和回环地址
                :local ipv6Prefix [:pick $candidate 0 4]

                :if (($ipv6Prefix != "fe80") && ($candidate != "::1") && ([:len $candidate] > 0)) do={
                    :set currentIp $candidate
                }
            }
        }
    }

    :if ([:len $currentIp] = 0) do={
        :log error ("AliDNS：接口没有有效公网IPv6地址，接口=" . $ipv6Interface)
        :error "获取IPv6地址失败"
    }
}

# ============================================================
# 检查最终地址
# ============================================================

:if ([:len $currentIp] = 0) do={
    :log error ("AliDNS：获取" . $dnsType . "记录地址失败")
    :error "获取地址失败"
}

# ============================================================
# 读取上次成功更新的地址
# ============================================================

:global aliDnsLastIPv4
:global aliDnsLastIPv6

:local lastIp ""

:if ($dnsType = "A") do={
    :set lastIp $aliDnsLastIPv4
}

:if ($dnsType = "AAAA") do={
    :set lastIp $aliDnsLastIPv6
}

# ============================================================
# 地址未变化时跳过请求
# ============================================================

:if ($currentIp = $lastIp) do={

    :log info ("AliDNS：" . $dnsType . "地址本地检测无变化，跳过更新，当前地址=" . $currentIp)

} else={

    # ========================================================
    # 构造POST数据
    # ========================================================

    :local postData ("id=" . $id . "&secret=" . $secret . "&domain=" . $domain . "&record=" . $record . "&type=" . $dnsType . "&ip=" . $currentIp)

    :log info ("AliDNS：准备更新" . $record . "." . $domain . "，类型=" . $dnsType . "，地址=" . $currentIp)

    # ========================================================
    # 发送HTTPS POST请求
    # ========================================================

    :local fetchResult
    :local fetchSuccess false

    :do {

        :set fetchResult [/tool fetch url=$apiUrl http-method=post http-header-field="Content-Type: application/x-www-form-urlencoded" http-data=$postData check-certificate=yes output=user as-value]

        :set fetchSuccess true

    } on-error={

        :set fetchSuccess false
        :log error "AliDNS：请求DDNS接口失败"

    }

    # ========================================================
    # 处理接口返回
    # ========================================================

    :if ($fetchSuccess = true) do={

        :local fetchStatus ($fetchResult->"status")
        :local responseData ($fetchResult->"data")

        :if ($fetchStatus = "finished") do={

            # 接口成功时返回内容包含“状态码：0”
            :if ([:find $responseData "状态码：0"] != nil) do={

                # 只有接口确认成功后，才记录当前地址
                :if ($dnsType = "A") do={
                    :set aliDnsLastIPv4 $currentIp
                }

                :if ($dnsType = "AAAA") do={
                    :set aliDnsLastIPv6 $currentIp
                }

                :log info ("AliDNS：" . $responseData)

            } else={

                :log error ("AliDNS：执行失败，接口返回=" . $responseData)

            }

        } else={

            :log error ("AliDNS：HTTP请求未完成，status=" . $fetchStatus)

        }
    }
}