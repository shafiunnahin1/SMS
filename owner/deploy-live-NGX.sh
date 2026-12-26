#!/usr/bin/env bash
# লাইভ সার্ভারে (WSL-এর sms-local-staging) D319 / NGX.1 চালু করার স্ক্রিপ্ট:
#   nginx redirect আর ভেতরের port (:8080) বা http লেখে না; /ips-live/ শুধু snlms.com ও www.snlms.com-এ খোলে।
# শুধু nginx নতুন সেটিংয়ে চালু হয়: api, ডেটাবেস, migration, frontend কিছুই ছোঁয় না।
#
# আগে Windows PowerShell-এ প্রজেক্ট ফোল্ডারে `git pull` করুন। তারপর WSL-এ:
#   cd "/mnt/e/Projects/School Management"
#   tr -d '\r' < owner/deploy-live-NGX.sh > ~/deploy-live-NGX.sh
#   bash ~/deploy-live-NGX.sh
set -euo pipefail

G=(git -c safe.directory="*")
cd "$("${G[@]}" rev-parse --show-toplevel 2>/dev/null || pwd)"
DC=(docker compose -p sms-local-staging -f docker-compose.prod.yml -f docker-compose.staging.yml)
step() { printf '\n==== %s ====\n' "$1"; }

step "১. কোড যাচাই"
"${G[@]}" log -1 --format='এখনকার commit: %h  %s'
grep -q 'absolute_redirect off;' infra/nginx.conf && grep -q 'location \^~ /ips-live/' infra/nginx.conf \
  || { echo "infra/nginx.conf-এ NGX.1-এর পরিবর্তন নেই। আগে Windows PowerShell-এ 'git pull' করুন।"; exit 1; }
echo "nginx.conf-এ নতুন সেটিং আছে।"

step "২. nginx নতুন সেটিংয়ে চালু"
"${DC[@]}" up -d --no-deps --force-recreate nginx
sleep 3
if ! "${DC[@]}" exec -T nginx nginx -t 2>&1; then
  echo "nginx-এর সেটিং ঠিক নেই। এই output আমাকে পাঠান।"; "${DC[@]}" logs --tail 30 nginx; exit 1
fi

step "৩. লাইভ সাইটে যাচাই"
code() { curl -s -o /dev/null -w '%{http_code}' "$1" || true; }
loc()  { curl -sI "$1" | tr -d '\r' | sed -n 's/^[Ll]ocation: //p' || true; }
FAIL=0
A="$(code https://snlms.com/ips-live/privacy)"; L="$(loc https://snlms.com/ips-live/privacy)"
echo "snlms.com/ips-live/privacy  -> $A  $L"
{ [ "$A" = "301" ] && ! printf '%s' "$L" | grep -q -e ':8080' -e '^http://'; } || FAIL=1
B="$(code https://snlms.com/ips-live/privacy/)"; echo "snlms.com/ips-live/privacy/ -> $B"; [ "$B" = "200" ] || FAIL=1
C="$(code https://ips.snlms.com/ips-live/privacy/)"; echo "ips.snlms.com/ips-live/privacy/ -> $C"; [ "$C" = "404" ] || FAIL=1
D="$(code https://snlms.com)"; echo "snlms.com -> $D"; [ "$D" = "200" ] || FAIL=1
if [ "$FAIL" = "0" ]; then echo "ঠিক আছে: সব যাচাই মিলেছে।"
else echo "কোনো যাচাই মেলেনি। উপরের সব output আমাকে পাঠান।"; exit 1; fi
