#!/usr/bin/env bash
# লাইভ সার্ভারে (WSL-এর sms-local-staging) কাজ নেওয়ার স্ক্রিপ্ট:
#   FEE.3 - ভর্তি ও প্রমোশন ফর্মে "মাসিক বেতন" (ক্লাসের অঙ্ক বসানো, বদলানো যায়); প্রোফাইলে শ্রেণিভিত্তিক বেতনের ইতিহাস (D324)
# FEE.3-এর নিজের কোনো migration নেই। FEE2 স্ক্রিপ্ট আগে না চালালে তার migration (fee_receipt_carries, নতুন খালি টেবিল)
# এখানে চলবে - FEE.2-এর কোডও এর মধ্যে আছে। কোনো পুরনো তথ্য মোছে বা বদলায় না।
#
# আগে Windows PowerShell-এ প্রজেক্ট ফোল্ডারে `git pull` করুন। তারপর WSL-এ:
#   cd "/mnt/e/Projects/School Management"
#   bash <(tr -d '\r' < owner/deploy-live-FEE3.sh)
#
# ধাপ: কোড যাচাই -> নতুন api image -> বাকি migration দেখানো ও আপনার অনুমতি -> ডেটাবেস backup
# -> api / queue-worker / scheduler নতুন কোডে -> migration -> cache পরিষ্কার -> frontend build -> যাচাই।
# কোনো password বা .env ফাইল এই স্ক্রিপ্ট দেখায় না।
set -euo pipefail

G=(git -c safe.directory="*")   # WSL থেকে Windows ড্রাইভের রিপোজিটরি পড়তে (শুধু এই কমান্ডগুলোর জন্য, কোনো সেটিং বদলায় না)
cd "$("${G[@]}" rev-parse --show-toplevel 2>/dev/null || pwd)"   # প্রজেক্ট ফোল্ডার থেকেই চালাতে হবে
DC=(docker compose -p sms-local-staging -f docker-compose.prod.yml -f docker-compose.staging.yml)
NEED=278a4bcd                      # FEE.3-এর শেষ commit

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
EXPECTED="2027_01_12_000001 (fee_receipt_carries)"
OTHER="$(echo "$PENDING_LIST" | grep -vE '2027_01_12_000001_' || true)"
if [ -n "$OTHER" ]; then
  echo
  echo "সতর্কতা: প্রত্যাশিত migration ($EXPECTED) ছাড়া আরও migration বাকি দেখাচ্ছে।"
  echo "নিশ্চিত না হলে থামুন এবং উপরের তালিকাটি আমাকে পাঠান।"
  ask "তবুও সবগুলো চালাবেন?"
elif [ -z "$PENDING_LIST" ]; then
  echo "কোনো migration বাকি নেই (FEE.3-এ নতুন migration নেই; ঠিক)।"
  ask "লাইভে নেবেন?"
else
  echo "FEE2-এর migration (fee_receipt_carries) এখনো বাকি; FEE.2-এর কোডসহ এখন চলবে।"
  ask "লাইভে নেবেন?"
fi

step "৪. ডেটাবেস backup (~/sms-backups ফোল্ডারে, শুধু আপনার কম্পিউটারে থাকে)"
mkdir -p "$HOME/sms-backups"
BK="$HOME/sms-backups/before-FEE3-$(date +%Y%m%d-%H%M%S).sql"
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

step "১০. সাইট যাচাই"
ST="$(curl -s -o /dev/null -w '%{http_code}' https://snlms.com || true)"
echo "https://snlms.com -> $ST"
[ "$ST" = "200" ] || echo "সতর্কতা: সাইট 200 দিচ্ছে না। এই লাইনটি আমাকে পাঠান।"
if "${DC[@]}" exec -T api php artisan migrate:status 2>/dev/null | grep -E '2027_01_12_000001_' | grep -qi ran; then
  echo "fee_receipt_carries migration চলেছে (ঠিক; FEE.2-এর টেবিল)"
else
  echo "সতর্কতা: fee_receipt_carries migration চলেছে বলে দেখা যাচ্ছে না। আমাকে জানান।"
fi

step "শেষ"
echo "ব্রাউজারে দেখুন (Ctrl+F5):"
echo "  - শিক্ষার্থী ভর্তি: শ্রেণি/শাখা বাছলে 'মাসিক বেতন' ঘরে ক্লাসের অঙ্ক বসে; ছেলে/মেয়ে বাছলে সেই অঙ্ক"
echo "  - প্রমোশন: নতুন শাখা বাছার পর টিক দেওয়া প্রত্যেকের পাশে 'মাসিক বেতন'"
echo "  - শিক্ষার্থীর প্রোফাইল > ভর্তি ট্যাব: প্রতি শ্রেণির পাশে 'মাসিক বেতন' (নিজস্ব / ক্লাসের)"
echo "  - সেখানে 'সম্পাদনা' চাপলে বেতন বদলানো যায়; খালি রাখলে ক্লাসের অঙ্ক"
echo "কিছু ভুল হলে backup আছে: $BK  (নিজে restore করবেন না, আমাকে জানান)"
