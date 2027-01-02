#!/usr/bin/env bash
# লাইভ সার্ভারে (WSL-এর sms-local-staging) চালু করার স্ক্রিপ্ট:
#   EXG.1-3 (D297) - পরীক্ষা গ্রুপ: গ্রুপ -> শ্রেণি -> প্রতিটি শ্রেণির পরীক্ষার রুটিন (নাম, তারিখ, সময়, বিষয়);
#   শিক্ষক নিজের শ্রেণি/বিষয়ে পরীক্ষা বানাতে পারবেন। (GRP স্ক্রিপ্ট না চালানো থাকলে সেটির কাজও এখানে হয়ে যাবে।)
# ২টি নতুন migration: exam_groups + exam_group_programs টেবিল, exams-এ exam_group_id, start_time, end_time।
# পুরনো পরীক্ষা, নম্বর ও ফলাফল কিছুই বদলায় না; সেগুলো "পুরনো পরীক্ষা" তালিকায় দেখাবে।
#
# আগে Windows PowerShell-এ প্রজেক্ট ফোল্ডারে `git pull` করুন। তারপর WSL-এ:
#   cd "/mnt/e/Projects/School Management"
#   bash <(tr -d '\r' < owner/deploy-live-EXG.sh)
#
set -euo pipefail

G=(git -c safe.directory="*")   # WSL থেকে Windows ড্রাইভের রিপোজিটরি পড়তে (শুধু এই কমান্ডগুলোর জন্য, কোনো সেটিং বদলায় না)
cd "$("${G[@]}" rev-parse --show-toplevel 2>/dev/null || pwd)"   # প্রজেক্ট ফোল্ডার থেকেই চালাতে হবে
DC=(docker compose -p sms-local-staging -f docker-compose.prod.yml -f docker-compose.staging.yml)
NEED=66db7363                      # EXG.2-এর commit (EXG.3 এর আগেরটি)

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
EXPECTED="2027_01_04_000001..000002 (exam_groups, exams.exam_group_id)"
OTHER="$(echo "$PENDING_LIST" | grep -vE '2026_12_31_000001_|2027_01_01_00000[1-4]_|2027_01_02_00000[1-3]_|2027_01_03_000001_|2027_01_04_00000[12]_' || true)"
if [ -n "$OTHER" ]; then
  echo
  echo "সতর্কতা: প্রত্যাশিত ($EXPECTED) ছাড়া আরও migration বাকি দেখাচ্ছে।"
  echo "নিশ্চিত না হলে থামুন এবং উপরের তালিকাটি আমাকে পাঠান।"
  ask "তবুও সবগুলো চালাবেন?"
elif [ -z "$PENDING_LIST" ]; then
  echo "কোনো migration বাকি নেই (আগেই চালানো হয়ে থাকতে পারে)।"
  ask "লাইভে নেবেন?"
else
  echo "প্রত্যাশিত migration বাকি আছে (পরীক্ষা গ্রুপ; আগের স্ক্রিপ্ট না চালানো থাকলে সেগুলোও)।"
  ask "লাইভে নেবেন?"
fi

step "৪. ডেটাবেস backup (~/sms-backups ফোল্ডারে, শুধু আপনার কম্পিউটারে থাকে)"
mkdir -p "$HOME/sms-backups"
BK="$HOME/sms-backups/before-EXG-$(date +%Y%m%d-%H%M%S).sql"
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
echo "ব্রাউজারে দেখুন (Ctrl+F5):"
echo "  - পরীক্ষা ও ফলাফল: 'নতুন পরীক্ষা গ্রুপ' -> নাম (যেমন সাপ্তাহিক পরীক্ষা), বছর, শ্রেণি বাছাই"
echo "  - গ্রুপ খুলে প্রতিটি শ্রেণিতে 'নতুন পরীক্ষা' -> নাম, তারিখ, সময়, বিষয়"
echo "  - পরীক্ষার বিষয়ে প্রশ্নের ধরন: বহুনির্বাচনী / সৃজনশীল / সংক্ষিপ্ত / ব্যবহারিক / অন্যান্য (নিজে লিখুন)"
echo "  - শিক্ষক হিসেবে ঢুকে: মেনুতে 'পরীক্ষা তৈরি' (শুধু নিজের শ্রেণি ও বিষয়)"
echo "  - পুরনো পরীক্ষাগুলো 'পুরনো পরীক্ষা' কার্ডে"
echo "GRP স্ক্রিপ্ট আগে না চালিয়ে থাকলে, পুরনো শাখার নাম থেকে গ্রুপ আলাদা করার তালিকা দেখতে:"
echo "  ${DC[*]} exec -T api php artisan academic:split-groups"
echo "কিছু ভুল হলে backup আছে: $BK  (নিজে restore করবেন না, আমাকে জানান)"
