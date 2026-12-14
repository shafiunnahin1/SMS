#!/usr/bin/env bash
# লাইভ সার্ভারে (WSL-এর sms-local-staging) কাজ নেওয়ার স্ক্রিপ্ট:
#   ACC.1-ACC.9 (D322) - ব্যক্তির দায়িত্ব পাতায় প্রতিটি অ্যাডমিন পাতা "কিছু না / দেখা / সম্পাদনা"; শিক্ষক / হিসাবরক্ষক / কর্মকর্তার
#   একটাই মেনু ("আমার | সব"); শিক্ষার্থী ও অভিভাবক পোর্টাল সেটিং; কখনো-দেওয়া-যায়-না তালিকা; বিভাগ ও স্টাফ-মোড সাইট থেকে সরানো।
# ৩টি migration:
#   2027_01_14_000001 - admin_page_grants-এ access কলাম (আগের সব অনুমতি = সম্পাদনা, কারও অধিকার কমে না)
#   2027_01_14_000002 - portal_page_settings (নতুন, খালি টেবিল; খালি = আগের মতো সব চালু)
#   2027_01_14_000003 - প্রত্যেকের বিভাগের দায়িত্ব অ্যাডমিন পাতার টিকে রূপান্তর (শুধু নতুন টিক যোগ; বিভাগের কোনো তথ্য মোছে না)
#
# আগে Windows PowerShell-এ প্রজেক্ট ফোল্ডারে `git pull` করুন। তারপর WSL-এ:
#   cd "/mnt/e/Projects/School Management"
#   bash <(tr -d '\r' < owner/deploy-live-FEE4.sh)
#
# ধাপ: কোড যাচাই -> নতুন api image -> বাকি migration দেখানো ও আপনার অনুমতি -> ডেটাবেস backup
# -> api / queue-worker / scheduler নতুন কোডে -> migration -> cache পরিষ্কার -> frontend build -> যাচাই।
# কোনো password বা .env ফাইল এই স্ক্রিপ্ট দেখায় না।
set -euo pipefail

G=(git -c safe.directory="*")   # WSL থেকে Windows ড্রাইভের রিপোজিটরি পড়তে (শুধু এই কমান্ডগুলোর জন্য, কোনো সেটিং বদলায় না)
cd "$("${G[@]}" rev-parse --show-toplevel 2>/dev/null || pwd)"   # প্রজেক্ট ফোল্ডার থেকেই চালাতে হবে
DC=(docker compose -p sms-local-staging -f docker-compose.prod.yml -f docker-compose.staging.yml)
NEED=6c5df947                      # ACC.9-এর commit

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
EXPECTED="2027_01_14_000001, 2027_01_14_000002, 2027_01_14_000003"
OTHER="$(echo "$PENDING_LIST" | grep -vE '2027_01_14_00000[123]_' || true)"
if [ -n "$OTHER" ]; then
  echo
  echo "সতর্কতা: প্রত্যাশিত migration ($EXPECTED) ছাড়া আরও migration বাকি দেখাচ্ছে।"
  echo "নিশ্চিত না হলে থামুন এবং উপরের তালিকাটি আমাকে পাঠান।"
  ask "তবুও সবগুলো চালাবেন?"
elif [ -z "$PENDING_LIST" ]; then
  echo "কোনো migration বাকি নেই - তিনটি আগেই চলেছে কি না নিচে যাচাই হবে।"
  ask "লাইভে নেবেন?"
else
  echo "প্রত্যাশিত migration বাকি আছে ($EXPECTED)।"
  ask "লাইভে নেবেন?"
fi

step "৪. ডেটাবেস backup (~/sms-backups ফোল্ডারে, শুধু আপনার কম্পিউটারে থাকে)"
mkdir -p "$HOME/sms-backups"
BK="$HOME/sms-backups/before-ACC-$(date +%Y%m%d-%H%M%S).sql"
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
MS="$("${DC[@]}" exec -T api php artisan migrate:status 2>/dev/null || true)"
for m in 2027_01_14_000001 2027_01_14_000002 2027_01_14_000003; do
  if echo "$MS" | grep -E "${m}_" | grep -qi ran; then echo "$m migration চলেছে (ঠিক)"; else echo "সতর্কতা: $m migration চলেছে বলে দেখা যাচ্ছে না। আমাকে জানান।"; fi
done

step "শেষ"
echo "ব্রাউজারে দেখুন (Ctrl+F5):"
echo "  - অ্যাডমিন > ব্যক্তির দায়িত্ব: একজন বাছাই করলে প্রতিটি পাতায় কিছু না / দেখা / সম্পাদনা"
echo "  - শিক্ষক হিসেবে লগইন: একটাই মেনু; টিক দেওয়া পাতায় 'আমার | সব'; 'দেখা' পাতায় যোগ/মুছা বোতাম নেই"
echo "  - অ্যাডমিন > সেটিংস > শিক্ষার্থী পোর্টাল / অভিভাবক পোর্টাল"
echo "  - কর্মকর্তা লগইন: আগের বিভাগের দায়িত্বের পাতাগুলো এখন মেনুতে অ্যাডমিন পাতা হিসেবে"
echo "কিছু ভুল হলে backup আছে: $BK  (নিজে restore করবেন না, আমাকে জানান)"
