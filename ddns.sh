#!/usr/bin/env sh
# DDNS Unified Console - POSIX shell client
#
# 通过环境变量配置，示例：
#   DDNS_API_URL=https://example.com/index.php \
#   DDNS_PROVIDER=aliyun \
#   DDNS_DOMAIN=example.com DDNS_RECORD=home DDNS_TYPE=A \
#   DDNS_ALIYUN_ACCESS_KEY_ID=xxx \
#   DDNS_ALIYUN_ACCESS_KEY_SECRET=xxx \
#   ./ddns.sh
#
# 如果 DDNS_IP 未设置：
# - A 使用 DDNS_IPV4_URL 获取 IPv4
# - AAAA 使用 DDNS_IPV6_URL 获取 IPv6
# - 默认使用公共纯文本 IP 服务，可通过 DDNS_IPV4_URL / DDNS_IPV6_URL 替换

set -eu

API_URL=${DDNS_API_URL:-https://example.com/index.php}
PROVIDER=${DDNS_PROVIDER:-aliyun}
DOMAIN=${DDNS_DOMAIN:-}
RECORD=${DDNS_RECORD:-@}
TYPE=${DDNS_TYPE:-A}
TTL=${DDNS_TTL:-600}
IP=${DDNS_IP:-}
LINE=${DDNS_DNSPOD_LINE:-默认}

ALIYUN_ACCESS_KEY_ID=${DDNS_ALIYUN_ACCESS_KEY_ID:-}
ALIYUN_ACCESS_KEY_SECRET=${DDNS_ALIYUN_ACCESS_KEY_SECRET:-}
DNSPOD_TOKEN=${DDNS_DNSPOD_TOKEN:-}
HUAWEI_ACCESS_KEY=${DDNS_HUAWEI_ACCESS_KEY:-}
HUAWEI_SECRET_KEY=${DDNS_HUAWEI_SECRET_KEY:-}
HUAWEI_REGION=${DDNS_HUAWEI_REGION:-cn-north-4}
HUAWEI_ENDPOINT=${DDNS_HUAWEI_ENDPOINT:-}

CONNECT_TIMEOUT=${DDNS_CONNECT_TIMEOUT:-10}
TIMEOUT=${DDNS_TIMEOUT:-30}
IPV4_URL=${DDNS_IPV4_URL:-https://api.ipify.org}
IPV6_URL=${DDNS_IPV6_URL:-https://api64.ipify.org}

fail() {
    printf 'DDNS: %s\n' "$*" >&2
    exit 1
}

[ -n "$DOMAIN" ] || fail 'DDNS_DOMAIN 不能为空'
[ "$TYPE" = 'A' ] || [ "$TYPE" = 'AAAA' ] || fail 'DDNS_TYPE 只能是 A 或 AAAA'
[ "$PROVIDER" = 'aliyun' ] || [ "$PROVIDER" = 'dnspod' ] || [ "$PROVIDER" = 'huaweicloud' ] || fail 'DDNS_PROVIDER 只能是 aliyun、dnspod 或 huaweicloud'

if [ -z "$IP" ]; then
    if [ "$TYPE" = 'A' ]; then
        IP=$(curl --silent --show-error --fail --ipv4 \
            --connect-timeout "$CONNECT_TIMEOUT" --max-time "$TIMEOUT" "$IPV4_URL") \
            || fail '获取公网 IPv4 失败，请设置 DDNS_IP'
    else
        IP=$(curl --silent --show-error --fail --ipv6 \
            --connect-timeout "$CONNECT_TIMEOUT" --max-time "$TIMEOUT" "$IPV6_URL") \
            || fail '获取公网 IPv6 失败，请设置 DDNS_IP'
    fi
    IP=$(printf '%s' "$IP" | tr -d '\r\n')
fi

[ -n "$IP" ] || fail 'DDNS_IP 不能为空'

CURL_COMMON="--silent --show-error --connect-timeout $CONNECT_TIMEOUT --max-time $TIMEOUT"

case "$PROVIDER" in
    aliyun)
        [ -n "$ALIYUN_ACCESS_KEY_ID" ] || fail 'DDNS_ALIYUN_ACCESS_KEY_ID 不能为空'
        [ -n "$ALIYUN_ACCESS_KEY_SECRET" ] || fail 'DDNS_ALIYUN_ACCESS_KEY_SECRET 不能为空'
        RESPONSE=$(curl $CURL_COMMON -X POST \
            -H 'Accept: application/json' \
            -H 'Content-Type: application/x-www-form-urlencoded' \
            --data-urlencode 'action=update' \
            --data-urlencode "provider=$PROVIDER" \
            --data-urlencode "domain=$DOMAIN" \
            --data-urlencode "record=$RECORD" \
            --data-urlencode "type=$TYPE" \
            --data-urlencode "ip=$IP" \
            --data-urlencode "ttl=$TTL" \
            --data-urlencode "access_key_id=$ALIYUN_ACCESS_KEY_ID" \
            --data-urlencode "access_key_secret=$ALIYUN_ACCESS_KEY_SECRET" \
            "$API_URL") || fail '请求统一接口失败'
        ;;
    dnspod)
        [ -n "$DNSPOD_TOKEN" ] || fail 'DDNS_DNSPOD_TOKEN 不能为空'
        RESPONSE=$(curl $CURL_COMMON -X POST \
            -H 'Accept: application/json' \
            -H 'Content-Type: application/x-www-form-urlencoded' \
            --data-urlencode 'action=update' \
            --data-urlencode "provider=$PROVIDER" \
            --data-urlencode "domain=$DOMAIN" \
            --data-urlencode "record=$RECORD" \
            --data-urlencode "type=$TYPE" \
            --data-urlencode "ip=$IP" \
            --data-urlencode "ttl=$TTL" \
            --data-urlencode "token=$DNSPOD_TOKEN" \
            --data-urlencode "line=$LINE" \
            "$API_URL") || fail '请求统一接口失败'
        ;;
    huaweicloud)
        [ -n "$HUAWEI_ACCESS_KEY" ] || fail 'DDNS_HUAWEI_ACCESS_KEY 不能为空'
        [ -n "$HUAWEI_SECRET_KEY" ] || fail 'DDNS_HUAWEI_SECRET_KEY 不能为空'
        RESPONSE=$(curl $CURL_COMMON -X POST \
            -H 'Accept: application/json' \
            -H 'Content-Type: application/x-www-form-urlencoded' \
            --data-urlencode 'action=update' \
            --data-urlencode "provider=$PROVIDER" \
            --data-urlencode "domain=$DOMAIN" \
            --data-urlencode "record=$RECORD" \
            --data-urlencode "type=$TYPE" \
            --data-urlencode "ip=$IP" \
            --data-urlencode "ttl=$TTL" \
            --data-urlencode "access_key=$HUAWEI_ACCESS_KEY" \
            --data-urlencode "secret_key=$HUAWEI_SECRET_KEY" \
            --data-urlencode "region=$HUAWEI_REGION" \
            --data-urlencode "endpoint=$HUAWEI_ENDPOINT" \
            "$API_URL") || fail '请求统一接口失败'
        ;;
esac

printf '%s\n' "$RESPONSE"

case "$RESPONSE" in
    *'"ok":true'*)
        exit 0
        ;;
    *)
        exit 1
        ;;
esac
