#!/usr/bin/env bash
# লাইভ সার্ভারে (WSL-এর sms-local-staging) IPS Live-এর নতুন privacy পাতা চালু করার স্ক্রিপ্ট।
# পাতাটি frontend/public/ips-live/privacy/index.html (commit 27bf86d1, D282 IPS.1)। শুধু frontend আবার build হয়:
# api, ডেটাবেস, migration কিছুই ছোঁয় না।
#
# আগে Windows PowerShell-এ প্রজেক্ট ফোল্ডারে `git pull` করুন। তারপর WSL-এ:
#   cd "/mnt/e/Projects/School Management"
#   bash <(tr -d '\r' < owner/deploy-live-IPS-privacy.sh)
set -euo pipefail

G=(git -c safe.directory="*")
cd "$("${G[@]}" rev-parse --show-toplevel 2>/dev/null || pwd)"
DC=(docker compose -p sms-local-staging -f docker-compose.prod.yml -f docker-compose.staging.yml)
NEED=27bf86d1                      # নতুন privacy পাতার commit
step() { printf '\n==== %s ====\n' "$1"; }

step "১. কোড যাচাই"
"${G[@]}" log -1 --format='এখনকার commit: %h  %s'
if ! "${G[@]}" merge-base --is-ancestor "$NEED" HEAD 2>/dev/null; then
  echo "এই ফোল্ডারে নতুন privacy পাতা ($NEED) নেই। আগে Windows PowerShell-এ 'git pull' করুন।"; exit 1
fi
F=frontend/public/ips-live/privacy/index.html
for w in "religion" "blood group" "students, teachers"; do
  grep -qi "$w" "$F" || { echo "ফাইলে '$w' নেই: এটি নতুন পাতা নয়। থামানো হলো।"; exit 1; }
done
echo "ফাইলে নতুন লেখা আছে।"

step "২. frontend নতুন করে build (২-৪ মিনিট)"
"${DC[@]}" up -d --build --force-recreate --no-deps frontend-build
OUT="$("${DC[@]}" wait frontend-build 2>&1)" || true
CODE="$(printf '%s\n' "$OUT" | sed -nE 's/.*status code ([0-9]+).*/\1/p; s/^([0-9]+)$/\1/p' | tail -1)"
CODE="${CODE:-unknown}"
if [ "$CODE" = "0" ]; then echo "frontend build সফল।"
elif [ "$CODE" = "unknown" ]; then echo "build শেষ হওয়ার অপেক্ষা করা যায়নি; ৩ মিনিট অপেক্ষা করে যাচাই চলবে।"; sleep 180
else echo "frontend build ব্যর্থ (exit $CODE)। এই output আমাকে পাঠান:"; "${DC[@]}" logs --tail 30 frontend-build; exit 1; fi

step "৩. লাইভ সাইটে যাচাই (cache এড়িয়ে)"
URL="https://snlms.com/ips-live/privacy/?n=$RANDOM"
curl -s -o /dev/null -w "HTTP status: %{http_code}\n" "$URL"
RES="$(curl -s "$URL" | grep -o -i 'religion\|blood group\|quiz\|students, teachers' | sort | uniq -c)"
echo "$RES"
MISSING=""
for w in "religion" "blood group" "quiz" "students, teachers"; do echo "$RES" | grep -qi "$w" || MISSING="$MISSING '$w'"; done
if [ -z "$MISSING" ]; then echo "ঠিক আছে: লাইভ পাতায় নতুন লেখা এসেছে।"
else echo "লাইভ পাতায় এখনো পাওয়া যায়নি:$MISSING। উপরের সব output আমাকে পাঠান।"; exit 1; fi
