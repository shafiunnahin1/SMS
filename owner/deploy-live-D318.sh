#!/usr/bin/env bash
# লাইভ সার্ভারে (WSL-এর sms-local-staging) চালু করার স্ক্রিপ্ট:
#   D318 - ফর্ম থেকে ৫ম/৮ম শ্রেণির বোর্ড-ফল বাদ, এসএসসি শুধু কলেজে; ড্যাশবোর্ডে "ওয়ালেট ব্যালেন্স"; কৃতী শিক্ষার্থী মেন্যু
#   (বৃত্তি, এসএসসি/এইচএসসি GPA ও গ্রেড, পাবলিক হোম পেজে); ছোট ভাই-বোনের ভর্তির রিমাইন্ডার; ঠিকানা দিয়ে ছাত্রছাত্রী ফিল্টার।
# ১টি নতুন migration: site_achievers-এ পরীক্ষা, বৃত্তির ধরন, GPA ও গ্রেডের ঘর। কিছু মোছা হয় না।
#
# আগে Windows PowerShell-এ প্রজেক্ট ফোল্ডারে `git pull` করুন। তারপর WSL-এ (স্ক্রিপ্ট ফাইল থেকে চালান, pipe করে নয়):
#   cd "/mnt/e/Projects/School Management"
#   tr -d '\r' < owner/deploy-live-D318.sh > ~/deploy-live-D318.sh
#   bash ~/deploy-live-D318.sh
#
set -euo pipefail

G=(git -c safe.directory="*")   # WSL থেকে Windows ড্রাইভের রিপোজিটরি পড়তে (শুধু এই কমান্ডগুলোর জন্য, কোনো সেটিং বদলায় না)
cd "$("${G[@]}" rev-parse --show-toplevel 2>/dev/null || pwd)"   # প্রজেক্ট ফোল্ডার থেকেই চালাতে হবে
DC=(docker compose -p sms-local-staging -f docker-compose.prod.yml -f docker-compose.staging.yml)
NEED_FILE=api/database/migrations/2027_01_09_000001_add_results_to_site_achievers_table.php   # ACH.1-এর migration (সবচেয়ে নতুন)

step() { printf '\n==== %s ====\n' "$1"; }
ask()  { read -r -p "$1 (yes লিখে Enter, অন্য কিছু = থামুন): " a; [ "$a" = "yes" ] || { echo "থামানো হলো। লাইভ সাইটে এখনো কিছু বদলানো হয়নি।"; exit 1; }; }

step "১. কোড যাচাই"
"${G[@]}" log -1 --format='এখনকার commit: %h  %s'
if [ ! -f "$NEED_FILE" ]; then
  echo "এই ফোল্ডারে আজকের কোড (D318) নেই। আগে Windows PowerShell-এ 'git pull' করুন।"; exit 1
fi

step "২. নতুন api image তৈরি (চলমান সাইট এখনো পুরনো কোডেই থাকবে; কয়েক মিনিট লাগতে পারে)"
"${DC[@]}" build api

step "৩. কোন migration বাকি আছে"
PENDING="$("${DC[@]}" run --rm --no-deps -T api php artisan migrate:status --pending 2>&1 </dev/null || true)"
echo "$PENDING"
PENDING_LIST="$(echo "$PENDING" | grep -E '^ *[0-9]{4}_[0-9]{2}_[0-9]{2}_[0-9]{6}_' || true)"
EXPECTED="2027_01_09_000001 (কৃতী শিক্ষার্থীর ফল; আগের স্ক্রিপ্ট না চালানো থাকলে সেগুলোর migration)"
OTHER="$(echo "$PENDING_LIST" | grep -vE '2026_12_31_000001_|2027_01_01_00000[1-4]_|2027_01_02_00000[1-3]_|2027_01_03_000001_|2027_01_04_00000[12]_|2027_01_05_00000[1-4]_|2027_01_06_000001_|2027_01_07_000001_|2027_01_08_00000[12]_|2027_01_09_000001_' || true)"
if [ -n "$OTHER" ]; then
  echo
  echo "সতর্কতা: প্রত্যাশিত ($EXPECTED) ছাড়া আরও migration বাকি দেখাচ্ছে।"
  echo "নিশ্চিত না হলে থামুন এবং উপরের তালিকাটি আমাকে পাঠান।"
  ask "তবুও সবগুলো চালাবেন?"
elif [ -z "$PENDING_LIST" ]; then
  echo "কোনো migration বাকি নেই (আগেই চালানো হয়ে থাকতে পারে)।"
  ask "লাইভে নেবেন?"
else
  echo "প্রত্যাশিত migration বাকি আছে (কৃতী শিক্ষার্থীর ফল; আগের স্ক্রিপ্ট না চালানো থাকলে সেগুলোও)।"
  ask "লাইভে নেবেন?"
fi

step "৪. ডেটাবেস backup (~/sms-backups ফোল্ডারে, শুধু আপনার কম্পিউটারে থাকে)"
mkdir -p "$HOME/sms-backups"
BK="$HOME/sms-backups/before-D318-$(date +%Y%m%d-%H%M%S).sql"
if ! "${DC[@]}" exec -T mysql sh -c 'exec mysqldump --single-transaction --routines -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' > "$BK" 2>/dev/null || [ ! -s "$BK" ]; then
  echo "backup নেওয়া যায়নি, তাই থামানো হলো। লাইভ সাইটে কিছু বদলানো হয়নি।"; rm -f "$BK"; exit 1
fi
echo "backup: $BK ($(du -h "$BK" | cut -f1))"

step "৫. api, queue-worker, scheduler নতুন কোডে চালু"
"${DC[@]}" up -d --no-deps --force-recreate api queue-worker scheduler

step "৬. migration"
"${DC[@]}" exec -T api php artisan migrate --force

step "৭. storage-এর মালিক ঠিক করা ও cache পরিষ্কার"
"${DC[@]}" exec -T -u root api chown -R www-data:www-data storage
"${DC[@]}" exec -T api php artisan cache:clear
"${DC[@]}" exec -T api php artisan route:clear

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

step "১০. সাইট ও ছবির লিংক যাচাই"
ST="$(curl -s -o /dev/null -w '%{http_code}' https://snlms.com || true)"
echo "https://snlms.com -> $ST"
[ "$ST" = "200" ] || echo "সতর্কতা: সাইট 200 দিচ্ছে না। এই লাইনটি আমাকে পাঠান।"
# স্বাক্ষর ছাড়া একটি গোপন লিংক: Laravel-এ পৌঁছালে 403 (স্বাক্ষর নেই); আগের মতো ভুল জায়গায় গেলে 404 বা 200
PV="$(curl -s -o /dev/null -w '%{http_code}' https://snlms.com/storage/img-check/none.jpg || true)"
echo "স্বাক্ষর ছাড়া গোপন লিংক -> $PV (403 হলে ঠিক: লিংক এখন Laravel যাচাই করছে)"
[ "$PV" = "403" ] || echo "সতর্কতা: 403 আসেনি। এই লাইনটি আমাকে পাঠান।"

step "শেষ"
echo "ব্রাউজারে দেখুন (Ctrl+F5) এবং এখন যা করবেন:"
echo "  - ভর্তি ফর্ম: ৫ম/৮ম শ্রেণির বোর্ড-ফলের ঘর নেই; এসএসসির ঘর শুধু কলেজে"
echo "  - ড্যাশবোর্ড: 'এসএমএস ক্রেডিট'-এর জায়গায় 'ওয়ালেট ব্যালেন্স'"
echo "  - মেন্যু 'কৃতী শিক্ষার্থী': বৃত্তি (ট্যালেন্টপুল/সাধারণ/অন্য) বা এসএসসি/এইচএসসি GPA-গ্রেড যোগ করুন; পাবলিক হোম পেজে দেখুন; দরকারে লুকান"
echo "  - ছাত্রের ফর্মে ছোট ভাই-বোনের জন্মতারিখ ও শ্রেণি দিন; ড্যাশবোর্ডে ভর্তির রিমাইন্ডার আসবে, 'ভর্তি করুন' চাপলে ফর্মে পরিবারের তথ্য বসে থাকবে"
echo "  - ছাত্রছাত্রী তালিকা: জেলা > উপজেলা > ইউনিয়ন > গ্রাম > মহল্লা দিয়ে ফিল্টার (বাক্সে লিখে তালিকা ছোট করুন)"
echo "কিছু ভুল হলে backup আছে: $BK  (নিজে restore করবেন না, আমাকে জানান)"
