#!/usr/bin/env bash
# লাইভ সার্ভারে (WSL-এর sms-local-staging) কাজ নেওয়ার স্ক্রিপ্ট:
#   FRR.1 (D343/D344) - চূড়ান্ত ফলের নিয়ম: পরীক্ষা-গ্রুপ ধরে ওজন, ধারাবাহিক মূল্যায়ন, ফেল-বিষয়ের ছাড়, সমান নম্বরের নিয়ম, অন্য শ্রেণিতে কপি।
# কোনো migration নেই, ডেটাবেস বদলায় না। FAF-এর স্ক্রিপ্ট (owner/deploy-live-FAF.sh) আগে চালানো থাকতে হবে।
#
# আগে Windows PowerShell-এ প্রজেক্ট ফোল্ডারে `git pull` করুন। তারপর WSL-এ:
#   cd "/mnt/e/Projects/School Management"
#   bash <(tr -d '\r' < owner/deploy-live-FRR1.sh)
#
# ধাপ: কোড যাচাই -> নতুন api image -> কোনো migration বাকি নেই তা যাচাই ও আপনার অনুমতি
# -> api / queue-worker / scheduler নতুন কোডে -> cache পরিষ্কার -> frontend build -> যাচাই।
# কোনো password বা .env ফাইল এই স্ক্রিপ্ট দেখায় না।
set -euo pipefail

G=(git -c safe.directory="*")   # WSL থেকে Windows ড্রাইভের রিপোজিটরি পড়তে (শুধু এই কমান্ডগুলোর জন্য, কোনো সেটিং বদলায় না)
cd "$("${G[@]}" rev-parse --show-toplevel 2>/dev/null || pwd)"   # প্রজেক্ট ফোল্ডার থেকেই চালাতে হবে
DC=(docker compose -p sms-local-staging -f docker-compose.prod.yml -f docker-compose.staging.yml)
NEED=1733afd4                      # FRR.1-এর commit

step() { printf '\n==== %s ====\n' "$1"; }
ask()  { read -r -p "$1 (yes লিখে Enter, অন্য কিছু = থামুন): " a; [ "$a" = "yes" ] || { echo "থামানো হলো। লাইভ সাইটে এখনো কিছু বদলানো হয়নি।"; exit 1; }; }

step "১. কোড যাচাই"
"${G[@]}" log -1 --format='এখনকার commit: %h  %s'
if ! "${G[@]}" merge-base --is-ancestor "$NEED" HEAD 2>/dev/null; then
  echo "এই ফোল্ডারে আজকের কোড ($NEED) নেই। আগে Windows PowerShell-এ 'git pull' করুন।"; exit 1
fi

step "২. নতুন api image তৈরি (চলমান সাইট এখনো পুরনো কোডেই থাকবে; কয়েক মিনিট লাগতে পারে)"
"${DC[@]}" build api

step "৩. কোনো migration বাকি নেই তো"
PENDING="$("${DC[@]}" run --rm --no-deps -T api php artisan migrate:status --pending 2>&1 || true)"
PENDING_LIST="$(echo "$PENDING" | grep -E '^ *[0-9]{4}_[0-9]{2}_[0-9]{2}_[0-9]{6}_' || true)"
if [ -n "$PENDING_LIST" ]; then
  echo "$PENDING_LIST"
  echo "migration বাকি আছে। আগে owner/deploy-live-EXF3.sh চালান (ওটা backup নিয়ে migration চালায়), তারপর এটি।"
  echo "লাইভ সাইটে এখনো কিছু বদলানো হয়নি।"; exit 1
fi
echo "কোনো migration বাকি নেই (ঠিক)। এই কাজে ডেটাবেস বদলায় না।"
ask "লাইভে নেবেন?"

step "৪. api, queue-worker, scheduler নতুন কোডে চালু"
"${DC[@]}" up -d --no-deps --force-recreate api queue-worker scheduler

step "৫. storage-এর মালিক ঠিক করা ও cache পরিষ্কার"
"${DC[@]}" exec -T -u root api chown -R www-data:www-data storage
"${DC[@]}" exec -T api php artisan cache:clear
"${DC[@]}" exec -T api php artisan route:clear

step "৬. frontend নতুন করে build (২-৪ মিনিট)"
"${DC[@]}" up -d --build --force-recreate --no-deps frontend-build
# `docker compose wait` কোনো সংস্করণে শুধু সংখ্যা, কোনোটিতে "... exited with status code N" লেখে: দুটোই পড়া হয়
OUT="$("${DC[@]}" wait frontend-build 2>&1)" || true
CODE="$(printf '%s\n' "$OUT" | sed -nE 's/.*status code ([0-9]+).*/\1/p; s/^([0-9]+)$/\1/p' | tail -1)"
CODE="${CODE:-unknown}"
if [ "$CODE" = "0" ]; then echo "frontend build সফল।"
elif [ "$CODE" = "unknown" ]; then
  echo "build শেষ হওয়ার অপেক্ষা করা যায়নি। ২-৩ মিনিট পর এটি চালিয়ে দেখুন (শেষে 'built in' থাকলে ঠিক আছে):"
  echo "  ${DC[*]} logs --tail 5 frontend-build"
else
  echo "frontend build ব্যর্থ (exit $CODE)। এই output আমাকে পাঠান:"; "${DC[@]}" logs --tail 30 frontend-build; exit 1
fi

step "৭. nginx নতুন সেটিংয়ে চালু"
"${DC[@]}" up -d --no-deps --force-recreate nginx
sleep 3
if ! "${DC[@]}" exec -T nginx nginx -t 2>&1; then
  echo "nginx-এর সেটিং ঠিক নেই। এই output আমাকে পাঠান।"; "${DC[@]}" logs --tail 30 nginx; exit 1
fi

step "৮. সাইট যাচাই"
ST="$(curl -s -o /dev/null -w '%{http_code}' https://snlms.com || true)"
echo "https://snlms.com -> $ST"
[ "$ST" = "200" ] || echo "সতর্কতা: সাইট 200 দিচ্ছে না। এই লাইনটি আমাকে পাঠান।"

step "শেষ"
echo "ব্রাউজারে দেখুন (Ctrl+F5):"
echo "  - পরীক্ষা -> ফাইনাল ফলাফল ও Tabulation -> নতুন ফলাফল-শিট"
echo "  - 'পরীক্ষা-গ্রুপ যোগ' দিয়ে অর্ধবার্ষিক ও বার্ষিক গ্রুপ বাছুন, ভার মোট ১০০ দিন"
echo "  - 'এত বিষয়ে ফেল করেও উত্তীর্ণ' আর 'সমান নম্বর হলে' ঘর দুটি দেখায়"
echo "  - একটি পরীক্ষামূলক শিট 'অন্য শ্রেণিতে কপি' করলে খসড়া হিসেবে আসে (আসল ফল প্রকাশ করবেন না)"
