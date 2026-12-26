#!/usr/bin/env bash
# লাইভ সার্ভারে (WSL-এর sms-local-staging) আজকের কাজ চালু করার স্ক্রিপ্ট:
# নতুন "ডোমেইন" সেটিংস পাতা (CDM.2, /admin/settings/domain), আর অন্য session-এর মোবাইল অ্যাপের অংশ
# (RM.2: ছাত্রের বকেয়া ও কর্মীদের sync)। এবার কোনো নতুন migration নেই; ডেটাবেসের গঠন বদলায় না।
# নিজের ডোমেইন এখনই কারো জন্য চালু হয় না: পাতাটি সবাই দেখবেন, কিন্তু custom_domain চালু না থাকলে শুধু নিজের
# ঠিকানা আর "এখনো চালু নেই" বার্তা দেখাবে।
#
# আগে Windows PowerShell-এ প্রজেক্ট ফোল্ডারে `git pull` করুন। তারপর WSL-এ:
#   cd "/mnt/e/Projects/School Management"
#   bash <(tr -d '\r' < owner/deploy-live-CDM2.sh)
# (tr অংশটি Windows-এর লাইন-শেষ চিহ্ন সরায়, যাতে git pull-এর পর bash ভুল না দেখায়)
#
# ধাপ: কোড যাচাই -> নতুন api image তৈরি -> বাকি migration দেখানো ও আপনার অনুমতি -> ডেটাবেস backup
# -> api / queue-worker / scheduler নতুন কোডে চালু -> migration -> storage-এর মালিক ঠিক -> cache পরিষ্কার -> frontend build।
# কোনো password বা .env ফাইল এই স্ক্রিপ্ট দেখায় না; backup-এর password container নিজের ভিতরে পড়ে।
set -euo pipefail

G=(git -c safe.directory="*")   # WSL থেকে Windows ড্রাইভের রিপোজিটরি পড়তে (শুধু এই কমান্ডগুলোর জন্য, কোনো সেটিং বদলায় না)
cd "$("${G[@]}" rev-parse --show-toplevel 2>/dev/null || pwd)"   # প্রজেক্ট ফোল্ডার থেকেই চালাতে হবে
DC=(docker compose -p sms-local-staging -f docker-compose.prod.yml -f docker-compose.staging.yml)
NEED=f9ce6d47                      # ডোমেইন পাতা (CDM.2) ও মোবাইলের অংশ সহ শাখার commit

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
  echo "সতর্কতা: এবার কোনো migration বাকি থাকার কথা নয়, কিন্তু উপরে কিছু বাকি দেখাচ্ছে।"
  echo "নিশ্চিত না হলে থামুন এবং এই তালিকাটি আমাকে পাঠান।"
  ask "তবুও সবগুলো চালাবেন?"
else
  echo "কোনো migration বাকি নেই (প্রত্যাশিত)।"
  ask "লাইভে নেবেন?"
fi

step "৪. ডেটাবেস backup (~/sms-backups ফোল্ডারে, শুধু আপনার কম্পিউটারে থাকে)"
mkdir -p "$HOME/sms-backups"
BK="$HOME/sms-backups/before-CDM2-$(date +%Y%m%d-%H%M%S).sql"
if ! "${DC[@]}" exec -T mysql sh -c 'exec mysqldump --single-transaction --routines -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' > "$BK" 2>/dev/null || [ ! -s "$BK" ]; then
  echo "backup নেওয়া যায়নি, তাই থামানো হলো। লাইভ সাইটে কিছু বদলানো হয়নি।"; rm -f "$BK"; exit 1
fi
echo "backup: $BK ($(du -h "$BK" | cut -f1))"

step "৫. api, queue-worker, scheduler নতুন কোডে চালু"
"${DC[@]}" up -d --no-deps --force-recreate api queue-worker scheduler

step "৬. migration (বাকি না থাকলে কিছুই করে না)"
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
echo "  - বাম মেনু: সেটিংস -> ডোমেইন। উপরে আপনার ঠিকানা ও কপি বাটন দেখাবে"
echo "  - custom_domain চালু না থাকলে নিচে 'নিজের ডোমেইন এখনো চালু নেই' বার্তা দেখাবে (এটাই ঠিক)"
echo "কিছু ভুল হলে backup আছে: $BK  (নিজে restore করবেন না, আমাকে জানান)"
