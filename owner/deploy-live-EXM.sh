#!/usr/bin/env bash
# লাইভ সার্ভারে (WSL-এর sms-local-staging) তিনটি কাজ নেওয়ার স্ক্রিপ্ট:
#   EXM.1 - "পরীক্ষা ও ফলাফল" এক মেন্যু, ফোল্ডার: সাল > পরীক্ষা গ্রুপ > শ্রেণি > পরীক্ষা (D323)
#   PRC.6 - SMS-এর মাসিক দাম ০ (D321); নতুন দাম module_prices-এ তোলা (পুরনো সারি মোছে না)
#   47875171 - সাবস্ক্রিপশন পাতার 500 error-এর সমাধান
# নতুন migration নেই। কোনো পুরনো তথ্য মোছে না।
#
# আগে Windows PowerShell-এ প্রজেক্ট ফোল্ডারে `git pull` করুন। তারপর WSL-এ:
#   cd "/mnt/e/Projects/School Management"
#   bash <(tr -d '\r' < owner/deploy-live-EXM.sh)
#
# ধাপ: কোড যাচাই -> নতুন api image -> migration দেখা -> ডেটাবেস backup
# -> api / queue-worker / scheduler নতুন কোডে -> cache পরিষ্কার -> নতুন দাম -> frontend build -> যাচাই।
# কোনো password বা .env ফাইল এই স্ক্রিপ্ট দেখায় না।
set -euo pipefail

G=(git -c safe.directory="*")   # WSL থেকে Windows ড্রাইভের রিপোজিটরি পড়তে (শুধু এই কমান্ডগুলোর জন্য, কোনো সেটিং বদলায় না)
cd "$("${G[@]}" rev-parse --show-toplevel 2>/dev/null || pwd)"   # প্রজেক্ট ফোল্ডার থেকেই চালাতে হবে
DC=(docker compose -p sms-local-staging -f docker-compose.prod.yml -f docker-compose.staging.yml)
NEED=0476c8bd                      # PRC.6-এর commit

step() { printf '\n==== %s ====\n' "$1"; }
ask()  { read -r -p "$1 (yes লিখে Enter, অন্য কিছু = থামুন): " a; [ "$a" = "yes" ] || { echo "থামানো হলো। লাইভ সাইটে এখনো কিছু বদলানো হয়নি।"; exit 1; }; }

step "১. কোড যাচাই"
"${G[@]}" log -1 --format='এখনকার commit: %h  %s'
if ! "${G[@]}" merge-base --is-ancestor "$NEED" HEAD 2>/dev/null; then
  echo "এই ফোল্ডারে আজকের কোড ($NEED) নেই। আগে Windows PowerShell-এ 'git pull' করুন।"; exit 1
fi

step "২. নতুন api image তৈরি (চলমান সাইট এখনো পুরনো কোডেই থাকবে; কয়েক মিনিট লাগতে পারে)"
"${DC[@]}" build api

step "৩. কোন migration বাকি আছে"
PENDING="$("${DC[@]}" run --rm --no-deps -T api php artisan migrate:status --pending 2>&1 || true)"
echo "$PENDING"
PENDING_LIST="$(echo "$PENDING" | grep -E '^ *[0-9]{4}_[0-9]{2}_[0-9]{2}_[0-9]{6}_' || true)"
if [ -n "$PENDING_LIST" ]; then
  echo
  echo "সতর্কতা: এই কাজে কোনো migration থাকার কথা নয়, কিন্তু বাকি দেখাচ্ছে।"
  echo "নিশ্চিত না হলে থামুন এবং উপরের তালিকাটি আমাকে পাঠান।"
  ask "তবুও চালাবেন?"
else
  echo "কোনো migration বাকি নেই (ঠিক আছে)।"
  ask "লাইভে নেবেন?"
fi

step "৪. ডেটাবেস backup (~/sms-backups ফোল্ডারে, শুধু আপনার কম্পিউটারে থাকে)"
mkdir -p "$HOME/sms-backups"
BK="$HOME/sms-backups/before-EXM-$(date +%Y%m%d-%H%M%S).sql"
if ! "${DC[@]}" exec -T mysql sh -c 'exec mysqldump --single-transaction --routines -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' > "$BK" 2>/dev/null || [ ! -s "$BK" ]; then
  echo "backup নেওয়া যায়নি, তাই থামানো হলো। লাইভ সাইটে কিছু বদলানো হয়নি।"; rm -f "$BK"; exit 1
fi
echo "backup: $BK ($(du -h "$BK" | cut -f1))"

step "৫. api, queue-worker, scheduler নতুন কোডে চালু"
"${DC[@]}" up -d --no-deps --force-recreate api queue-worker scheduler

step "৬. migration (থাকলে)"
"${DC[@]}" exec -T api php artisan migrate --force

step "৭. storage-এর মালিক ঠিক করা ও cache পরিষ্কার"
"${DC[@]}" exec -T -u root api chown -R www-data:www-data storage
"${DC[@]}" exec -T api php artisan cache:clear
"${DC[@]}" exec -T api php artisan route:clear

step "৭খ. নতুন দাম (PRC.6): আগে শুধু দেখানো, তারপর আপনার অনুমতিতে তোলা"
"${DC[@]}" exec -T api php artisan subscriptions:load-prices --dry-run
echo "উপরে দেখাচ্ছে কী যোগ হবে: শুধু SMS-এর নতুন দাম ০ হওয়ার কথা (বাকি সব আগের মতো)।"
ask "এই দামগুলো তুলবেন?"
"${DC[@]}" exec -T api php artisan subscriptions:load-prices

step "৮. frontend নতুন করে build (২-৪ মিনিট)"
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

step "৯. nginx নতুন সেটিংয়ে চালু"
"${DC[@]}" up -d --no-deps --force-recreate nginx
sleep 3
if ! "${DC[@]}" exec -T nginx nginx -t 2>&1; then
  echo "nginx-এর সেটিং ঠিক নেই। এই output আমাকে পাঠান।"; "${DC[@]}" logs --tail 30 nginx; exit 1
fi

step "১০. সাইট যাচাই"
ST="$(curl -s -o /dev/null -w '%{http_code}' https://snlms.com || true)"
echo "https://snlms.com -> $ST"
[ "$ST" = "200" ] || echo "সতর্কতা: সাইট 200 দিচ্ছে না। এই লাইনটি আমাকে পাঠান।"
EX="$(curl -s -o /dev/null -w '%{http_code}' https://ips.snlms.com/api/v1/exam-groups || true)"
echo "লগইন ছাড়া exam-groups (ips.snlms.com) -> $EX (401 হলে ঠিক)"
[ "$EX" = "401" ] || echo "সতর্কতা: 401 আসেনি। এই লাইনটি আমাকে পাঠান।"

step "শেষ"
echo "ব্রাউজারে দেখুন (Ctrl+F5):"
echo "  - মেন্যুতে 'ফলাফল' আলাদা নেই; 'পরীক্ষা ও ফলাফল' খুললে সালের ফোল্ডার"
echo "  - সাল > পরীক্ষা গ্রুপ > শ্রেণি > পরীক্ষা ক্রমে ঢোকা যায়; উপরের পথ (breadcrumb) দিয়ে ফেরা যায়"
echo "  - সাবস্ক্রিপশন পাতা খোলে; SMS-এর মাসিক দাম ০"
echo "কিছু ভুল হলে backup আছে: $BK  (নিজে restore করবেন না, আমাকে জানান)"
