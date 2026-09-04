# ============================================================
# AliDNS DDNS 更新脚本
# 适用于 RouterOS v7
#
# dnsType 设置：
#   A     更新 IPv4 解析
#   AAAA  更新 IPv6 解析
#
# 接口返回示例：
#   状态码：0 —— A记录更新成功>1.1.1.1
#   状态码：0 —— AAAA记录无变化，DDNS无需更新
# ============================================================

# ------------------------------------------------------------
# 阿里云 AccessKey
# ------------------------------------------------------------

:local id "新的AccessKeyId"
:local secret "新的AccessKeySecret"

# ------------------------------------------------------------
# 域名配置
# ------------------------------------------------------------

:local domain "77bx.com"
:local record "www"

# 选择解析类型：A 或 AAAA
:local dnsType "AAAA"

# ------------------------------------------------------------
# 网络接口
#
# IPv4 和 IPv6 可以使用不同接口。
# 如果都位于 pppoe-out1，可以填写相同名称。
# ------------------------------------------------------------

:local ipv4Interface "pppoe-out1"
:local ipv6Interface "pppoe-out1"

# ------------------------------------------------------------
# DDNS 接口
# 必须使用 HTTPS，PHP 接口只接受 POST。
# ------------------------------------------------------------

:local apiUrl "https://api.77bx.com/alidns/"

# 保存本次获取到的地址
:local currentIp ""

# ============================================================
# 检查记录类型
# ============================================================

:set dnsType [:toupper $dnsType]

:if (($dnsType != "A") && ($dnsType != "AAAA")) do={
    :log error ("AliDNS：不支持的记录类型 " . $dnsType . "，只允许A或AAAA")
    :error "AliDNS记录类型错误"
}

# ============================================================
# 获取 IPv4 地址
# ============================================================

:if ($dnsType = "A") do={

    :local addressIds [
        /ip address find where \
        interface=$ipv4Interface and \
        disabled=no and \
        invalid=no
    ]

    :if ([:len $addressIds] = 0) do={
        :log error (
            "AliDNS：接口 " . $ipv4Interface .
            " 没有可用IPv4地址"
        )
        :error "没有可用IPv4地址"
    }

    :local addressId [:pick $addressIds 0]
    :local addressWithPrefix [
        /ip address get $addressId address
    ]

    # 删除 /32、/24 等网络前缀
    :local slashPosition [:find $addressWithPrefix "/"]

    :if ($slashPosition != nil) do={
        :set currentIp [
            :pick $addressWithPrefix 0 $slashPosition
        ]
    } else={
        :set currentIp $addressWithPrefix
    }
}

# ============================================================
# 获取 IPv6 地址
# ============================================================

:if ($dnsType = "AAAA") do={

    /*
     * 遍历接口上的IPv6地址，选择第一个非fe80链路本地地址。
     * 动态IPv6、静态IPv6均可使用。
     */
    :foreach addressId in=[
        /ipv6 address find where \
        interface=$ipv6Interface and \
        disabled=no and \
        invalid=no
    ] do={

        :local candidate [
            /ipv6 address get $addressId address
        ]

        # 删除 /64 等网络前缀
        :local slashPosition [:find $candidate "/"]

        :if ($slashPosition != nil) do={
            :set candidate [
                :pick $candidate 0 $slashPosition
            ]
        }

        /*
         * 排除：
         *   fe80::/10 链路本地地址
         *   空地址
         *
         * currentIp为空时才赋值，确保选择第一个合适地址。
         */
        :if (
            ([:len $currentIp] = 0) &&
            ([:len $candidate] > 0) &&
            ([:pick $candidate 0 4] != "fe80")
        ) do={
            :set currentIp $candidate
        }
    }

    :if ([:len $currentIp] = 0) do={
        :log error (
            "AliDNS：接口 " . $ipv6Interface .
            " 没有可用公网IPv6地址"
        )
        :error "没有可用IPv6地址"
    }
}

# ============================================================
# 最终地址检查
# ============================================================

:if ([:len $currentIp] = 0) do={
    :log error (
        "AliDNS：获取 " . $dnsType .
        " 地址失败"
    )
    :error "获取IP地址失败"
}

# ============================================================
# 读取上次成功更新的地址
#
# IPv4和IPv6分别使用独立的全局变量，避免相互影响。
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
# 判断地址是否变化
# ============================================================

:if ($currentIp = $lastIp) do={

    :log info (
        "AliDNS：" . $dnsType .
        "地址本地检测无变化，跳过请求，当前地址=" .
        $currentIp
    )

} else={

    # ========================================================
    # 构造 POST 表单数据
    # ========================================================

    :local postData (
        "id=" . $id .
        "&secret=" . $secret .
        "&domain=" . $domain .
        "&record=" . $record .
        "&type=" . $dnsType .
        "&ip=" . $currentIp
    )

    :log info (
        "AliDNS：正在检查 " .
        $record . "." . $domain .
        "，类型=" . $dnsType .
        "，目标地址=" . $currentIp
    )

    # ========================================================
    # 发送 POST 请求
    # ========================================================

    :local fetchResult

    :onerror fetchError in={

        :set fetchResult [
            /tool fetch \
            url=$apiUrl \
            http-method=post \
            http-header-field="Content-Type: application/x-www-form-urlencoded" \
            http-data=$postData \
            check-certificate=yes \
            output=user \
            as-value
        ]

    } do={

        :log error (
            "AliDNS：请求接口失败，错误=" .
            $fetchError
        )
    }

    # ========================================================
    # 处理接口响应
    # ========================================================

    :if ([:typeof $fetchResult] != "nil") do={

        :local fetchStatus ($fetchResult->"status")
        :local responseData ($fetchResult->"data")

        :if ($fetchStatus != "finished") do={

            :log error (
                "AliDNS：HTTP请求未完成，status=" .
                $fetchStatus
            )

        } else={

            /*
             * 接口成功响应包含：
             *
             * 状态码：0
             *
             * 示例：
             * 状态码：0 —— AAAA记录更新成功>2409::1
             */

            :if ([:find $responseData "状态码：0"] != nil) do={

                # 只有接口确认成功后才保存地址
                :if ($dnsType = "A") do={
                    :set aliDnsLastIPv4 $currentIp
                }

                :if ($dnsType = "AAAA") do={
                    :set aliDnsLastIPv6 $currentIp
                }

                :log info (
                    "AliDNS：" . $responseData
                )

            } else={

                /*
                 * 状态码1：AccessKey、网络或阿里云API错误
                 * 状态码2：请求方法或参数错误
                 */

                :log error (
                    "AliDNS：执行失败，接口返回=" .
                    $responseData
                )
            }
        }
    }
}