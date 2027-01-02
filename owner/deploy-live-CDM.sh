#!/usr/bin/env bash
# লাইভ সার্ভারে (WSL-এর sms-local-staging) আজকের কাজ চালু করার স্ক্রিপ্ট:
# ছাত্রছাত্রী তালিকায় শ্রেণি-শাখা ও ছাঁকনি, মোবাইলে ৩D ক্যাম্পাসের আইকন-বার, নিজের ডোমেইনের backend (CDM.1),
# আর অন্য session-এর মোবাইল sync-এর অংশ (RM.2 part 2-3)।
# নিজের ডোমেইন এখনই কারো জন্য চালু হয় না: Cloudflare-এর তথ্য সার্ভারে বসানো ও প্রতিষ্ঠানে custom_domain চালু না করা পর্যন্ত
# শুধু একটি খালি টেবিল তৈরি হয়; প্রতি ১০ মিনিটের পরীক্ষাটি খালি টেবিলে কিছুই করে না।
#
# আগে Windows PowerShell-এ প্রজেক্ট ফোল্ডারে `git pull` করুন। তারপর WSL-এ:
#   cd "/mnt/e/Projects/School Management"
#   bash <(tr -d '\r' < owner/deploy-live-CDM.sh)
# (tr অংশটি Windows-এর লাইন-শেষ চিহ্ন সরায়, যাতে git pull-এর পর bash ভুল না দেখায়)
#
# ধাপ: কোড যাচাই -> নতুন api image তৈরি -> বাকি migration দেখানো ও আপনার অনুমতি -> ডেটাবেস backup
# -> api / queue-worker / scheduler নতুন কোডে চালু -> migration -> storage-এর মালিক ঠিক -> cache পরিষ্কার -> frontend build।
# কোনো password বা .env ফাইল এই স্ক্রিপ্ট দেখায় না; backup-এর password container নিজের ভিতরে পড়ে।
set -euo pipefail

G=(git -c safe.directory="*")   # WSL থেকে Windows ড্রাইভের রিপোজিটরি পড়তে (শুধু এই কমান্ডগুলোর জন্য, কোনো সেটিং বদলায় না)
cd "$("${G[@]}" rev-parse --show-toplevel 2>/dev/null || pwd)"   # প্রজেক্ট ফোল্ডার থেকেই চালাতে হবে
DC=(docker compose -p sms-local-staging -f docker-compose.prod.yml -f docker-compose.staging.yml)
NEED=6e0ed5d9                      # ৩D আইকন-বার সহ শাখার commit
EXPECTED_MIGRATION=2026_12_27_000001_create_institution_domains_table   # এবারের একমাত্র নতুন migration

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
OTHERS="$(echo "$PENDING" | grep -E '^ *[0-9]{4}_[0-9]{2}_[0-9]{2}_[0-9]{6}_' | grep -v "$EXPECTED_MIGRATION" || true)"
if [ -n "$OTHERS" ]; then
  echo
  echo "সতর্কতা: প্রত্যাশিত migration ($EXPECTED_MIGRATION) ছাড়াও অন্য migration বাকি আছে (উপরে দেখুন)।"
  echo "নিশ্চিত না হলে থামুন এবং এই তালিকাটি আমাকে পাঠান।"
  ask "তবুও সবগুলো চালাবেন?"
else
  ask "উপরের migration চালিয়ে লাইভে নেবেন?"
fi

step "৪. ডেটাবেস backup (~/sms-backups ফোল্ডারে, শুধু আপনার কম্পিউটারে থাকে)"
mkdir -p "$HOME/sms-backups"
BK="$HOME/sms-backups/before-CDM-$(date +%Y%m%d-%H%M%S).sql"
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

step "শেষ"
echo "ব্রাউজারে সাইট নতুন করে খুলুন (Ctrl+F5) এবং দেখুন:"
echo "  - ছাত্রছাত্রী তালিকা: শ্রেণি ও শাখা আলাদা কলামে, আর উপরে শ্রেণি ও শাখার ছাঁকনি"
echo "  - মোবাইলে snlms.com-এর ৩D ক্যাম্পাস: উপরের বারে শুধু আইকন, 'পরের গন্তব্য' লেখা বারের নিচে"
echo "কিছু ভুল হলে backup আছে: $BK  (নিজে restore করবেন না, আমাকে জানান)"
