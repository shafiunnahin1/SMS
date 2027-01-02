#!/usr/bin/env bash
# লাইভ সার্ভারে (WSL-এর sms-local-staging) কাজ নেওয়ার স্ক্রিপ্ট:
#   D364 (WEBD.7, GAL.1) - "গ্লসি" হোম পাতার নতুন নকশা আর ওয়েবসাইট সেটিংসে ফটো গ্যালারি (অ্যালবাম, একসাথে অনেক ছবি,
#   ক্যাপশন, ক্রম, লুকানো, মোছা), /gallery পাতা ও ওয়েবসাইট পাতার নির্দেশিকা।
# ১টি migration:
#   2027_01_23_000001 - নতুন টেবিল gallery_albums ও gallery_items (ছবির অ্যালবাম ও ছবি); পুরনো তথ্য বদলায় না
# তারপর PageGuideSeeder ও CashBookGuideSeeder: ওয়েবসাইট পাতার নির্দেশিকার নতুন লেখা বসায়; সুপার অ্যাডমিনের বদলানো লেখা কখনো বদলায় না।
#
# আগে Windows PowerShell-এ প্রজেক্ট ফোল্ডারে `git pull` করুন। তারপর WSL-এ (স্ক্রিপ্ট ফাইল থেকে চালান, pipe করে নয়):
#   cd "/mnt/e/Projects/School Management"
#   tr -d '\r' < owner/deploy-live-D364.sh > ~/deploy-live-D364.sh
#   bash ~/deploy-live-D364.sh
#
# ধাপ: কোড যাচাই -> নতুন api image -> বাকি migration দেখানো ও আপনার অনুমতি -> ডেটাবেস backup
# -> api / queue-worker / scheduler নতুন কোডে -> migration -> নির্দেশিকার লেখা -> cache পরিষ্কার -> frontend build -> যাচাই।
# কোনো password বা .env ফাইল এই স্ক্রিপ্ট দেখায় না।
set -euo pipefail

G=(git -c safe.directory="*")   # WSL থেকে Windows ড্রাইভের রিপোজিটরি পড়তে (শুধু এই কমান্ডগুলোর জন্য, কোনো সেটিং বদলায় না)
cd "$("${G[@]}" rev-parse --show-toplevel 2>/dev/null || pwd)"   # প্রজেক্ট ফোল্ডার থেকেই চালাতে হবে
DC=(docker compose -p sms-local-staging -f docker-compose.prod.yml -f docker-compose.staging.yml)
NEED_FILE=api/database/migrations/2027_01_23_000001_create_gallery_tables.php   # GAL.1-এর migration

step() { printf '\n==== %s ====\n' "$1"; }
ask()  { read -r -p "$1 (yes লিখে Enter, অন্য কিছু = থামুন): " a; [ "$a" = "yes" ] || { echo "থামানো হলো। লাইভ সাইটে এখনো কিছু বদলানো হয়নি।"; exit 1; }; }

step "১. কোড যাচাই"
"${G[@]}" log -1 --format='এখনকার commit: %h  %s'
if [ ! -f "$NEED_FILE" ]; then
  echo "এই ফোল্ডারে আজকের কোড (D364) নেই। আগে Windows PowerShell-এ 'git pull' করুন।"; exit 1
fi

step "২. নতুন api image তৈরি (চলমান সাইট এখনো পুরনো কোডেই থাকবে; কয়েক মিনিট লাগতে পারে)"
"${DC[@]}" build api

step "৩. কোন migration বাকি আছে"
PENDING="$("${DC[@]}" run --rm --no-deps -T api php artisan migrate:status --pending 2>&1 </dev/null || true)"
echo "$PENDING"
PENDING_LIST="$(echo "$PENDING" | grep -E '^ *[0-9]{4}_[0-9]{2}_[0-9]{2}_[0-9]{6}_' || true)"
EXPECTED="2027_01_23_000001"
OTHER="$(echo "$PENDING_LIST" | grep -vE '2027_01_23_000001_' || true)"
if [ -n "$OTHER" ]; then
  echo
  echo "সতর্কতা: প্রত্যাশিত migration ($EXPECTED) ছাড়া আরও migration বাকি দেখাচ্ছে।"
  echo "নিশ্চিত না হলে থামুন এবং উপরের তালিকাটি আমাকে পাঠান।"
  ask "তবুও সবগুলো চালাবেন?"
elif [ -z "$PENDING_LIST" ]; then
  echo "কোনো migration বাকি নেই - এটি আগেই চলেছে কি না নিচে যাচাই হবে।"
  ask "লাইভে নেবেন?"
else
  echo "প্রত্যাশিত migration বাকি আছে ($EXPECTED)।"
  ask "লাইভে নেবেন?"
fi

step "৪. ডেটাবেস backup (~/sms-backups ফোল্ডারে, শুধু আপনার কম্পিউটারে থাকে)"
mkdir -p "$HOME/sms-backups"
BK="$HOME/sms-backups/before-D364-$(date +%Y%m%d-%H%M%S).sql"
if ! "${DC[@]}" exec -T mysql sh -c 'exec mysqldump --single-transaction --routines -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' > "$BK" 2>/dev/null || [ ! -s "$BK" ]; then
  echo "backup নেওয়া যায়নি, তাই থামানো হলো। লাইভ সাইটে কিছু বদলানো হয়নি।"; rm -f "$BK"; exit 1
fi
echo "backup: $BK ($(du -h "$BK" | cut -f1))"

step "৫. api, queue-worker, scheduler নতুন কোডে চালু"
"${DC[@]}" up -d --no-deps --force-recreate api queue-worker scheduler

step "৬. migration"
"${DC[@]}" exec -T api php artisan migrate --force

step "৬ক. নির্দেশিকার লেখা (শুধু খালি পাতায়; বদলানো লেখা ছোঁয় না)"
"${DC[@]}" exec -T api php artisan db:seed --class=PageGuideSeeder --force
"${DC[@]}" exec -T api php artisan db:seed --class=CashBookGuideSeeder --force

step "৭. storage-এর মালিক ঠিক করা ও cache পরিষ্কার"
"${DC[@]}" exec -T -u root api chown -R www-data:www-data storage
"${DC[@]}" exec -T api php artisan cache:clear
"${DC[@]}" exec -T api php artisan route:clear

step "৭ক. ওয়েবসাইটের ছবির ফোল্ডার (storage link)"
# nginx নিজে চালু হওয়ার সময় ছবির ফোল্ডার জোড়ে (docker-compose.prod.yml, D293); api-র দিকের লিংকও এখানে নিশ্চিত করা হয়
"${DC[@]}" exec -T -u root api php artisan storage:link --force || echo "সতর্কতা: api-র storage link হয়নি; ছবি nginx দেয়, তাই সমস্যা নয়। তবু এই লাইনটি আমাকে পাঠান।"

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
MS="$("${DC[@]}" exec -T api php artisan migrate:status 2>/dev/null || true)"
for m in 2027_01_23_000001; do
  if echo "$MS" | grep -E "${m}_" | grep -qi ran; then echo "$m migration চলেছে (ঠিক)"; else echo "সতর্কতা: $m migration চলেছে বলে দেখা যাচ্ছে না। আমাকে জানান।"; fi
done

step "শেষ"
echo "ব্রাউজারে দেখুন (Ctrl+F5): https://ips.snlms.com/admin/settings/website"
echo "  - 'ফটো গ্যালারি' ট্যাবে অ্যালবাম তৈরি করে একটি ছবি দিন"
echo "  - https://ips.snlms.com/gallery পাতায় ছবিটি দেখা যাচ্ছে কি না দেখুন; ছবি না এলে আমাকে জানান"
echo "  - নতুন হোম পাতা চাইলে 'সাধারণ' ট্যাবে 'গ্লসি' ডিজাইন বেছে সংরক্ষণ করুন; না বাছলে এখনকার ডিজাইনই থাকবে"
