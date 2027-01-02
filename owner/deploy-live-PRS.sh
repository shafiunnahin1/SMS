#!/usr/bin/env bash
# লাইভ সার্ভারে (WSL-এর sms-local-staging) আজকের তিনটি কাজ চালু করার স্ক্রিপ্ট:
# PRS.1 (D283): বেতনের "পরিপূরক" রান - ১টি নতুন migration, payroll_runs.kind ঘর ১২ থেকে ১৬ অক্ষর। কোনো পুরনো তথ্য বদলায় বা মোছে না।
# PRC.3 (D288): নতুন দাম (সব মডিউল মাসে ৫,০০০) - শুধু দামের ফাইল, সাইটে কিছু বদলায় না।
# PUBDOC.1 (D289): snlms.com-এর মূল পাতায় প্রধান শিক্ষক ও কমিটির PDF-এর ডাউনলোড লিংক - frontend build লাগে।
#
# আগে Windows PowerShell-এ প্রজেক্ট ফোল্ডারে `git pull` করুন। তারপর WSL-এ:
#   cd "/mnt/e/Projects/School Management"
#   bash <(tr -d '\r' < owner/deploy-live-PRS.sh)
# (tr অংশটি Windows-এর লাইন-শেষ চিহ্ন সরায়, যাতে git pull-এর পর bash ভুল না দেখায়)
#
# ধাপ: কোড যাচাই -> নতুন api image তৈরি -> বাকি migration দেখানো ও আপনার অনুমতি -> ডেটাবেস backup
# -> api / queue-worker / scheduler নতুন কোডে চালু -> migration -> storage-এর মালিক ঠিক -> cache পরিষ্কার -> frontend build -> PDF যাচাই।
# কোনো password বা .env ফাইল এই স্ক্রিপ্ট দেখায় না; backup-এর password container নিজের ভিতরে পড়ে।
set -euo pipefail

G=(git -c safe.directory="*")   # WSL থেকে Windows ড্রাইভের রিপোজিটরি পড়তে (শুধু এই কমান্ডগুলোর জন্য, কোনো সেটিং বদলায় না)
cd "$("${G[@]}" rev-parse --show-toplevel 2>/dev/null || pwd)"   # প্রজেক্ট ফোল্ডার থেকেই চালাতে হবে
DC=(docker compose -p sms-local-staging -f docker-compose.prod.yml -f docker-compose.staging.yml)
NEED=cd96551c                      # PRS.1, PRC.3 ও PUBDOC.1 সহ শাখার commit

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
EXPECTED="2026_12_29_000001_widen_payroll_runs_kind"
OTHER="$(echo "$PENDING_LIST" | grep -vE '2026_12_29_000001_' || true)"
if [ -n "$OTHER" ]; then
  echo
  echo "সতর্কতা: প্রত্যাশিত ১টি ($EXPECTED) ছাড়া আরও migration বাকি দেখাচ্ছে।"
  echo "নিশ্চিত না হলে থামুন এবং উপরের তালিকাটি আমাকে পাঠান।"
  ask "তবুও সবগুলো চালাবেন?"
elif [ -z "$PENDING_LIST" ]; then
  echo "কোনো migration বাকি নেই (আগেই চালানো হয়ে থাকতে পারে)।"
  ask "লাইভে নেবেন?"
else
  echo "প্রত্যাশিত migration বাকি আছে (বেতন-রানের ধরনের ঘর ১৬ অক্ষর)।"
  ask "লাইভে নেবেন?"
fi

step "৪. ডেটাবেস backup (~/sms-backups ফোল্ডারে, শুধু আপনার কম্পিউটারে থাকে)"
mkdir -p "$HOME/sms-backups"
BK="$HOME/sms-backups/before-PRS-$(date +%Y%m%d-%H%M%S).sql"
if ! "${DC[@]}" exec -T mysql sh -c 'exec mysqldump --single-transaction --routines -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' > "$BK" 2>/dev/null || [ ! -s "$BK" ]; then
  echo "backup নেওয়া যায়নি, তাই থামানো হলো। লাইভ সাইটে কিছু বদলানো হয়নি।"; rm -f "$BK"; exit 1
fi
echo "backup: $BK ($(du -h "$BK" | cut -f1))"

step "৫. api, queue-worker, scheduler নতুন কোডে চালু"
"${DC[@]}" up -d --no-deps --force-recreate api queue-worker scheduler

step "৬. migration (বেতন-রানের ধরনের ঘর ১৬ অক্ষর)"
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

step "৯. PDF যাচাই"
for u in https://snlms.com/downloads/snlms-brochure-bn.pdf; do
  H="$(curl -sI "$u" || true)"
  ST="$(printf '%s\n' "$H" | head -1)"; CT="$(printf '%s\n' "$H" | grep -i '^content-type' | tr -d '\r' || true)"
  echo "$u -> $ST  $CT"
  printf '%s' "$CT" | grep -qi 'application/pdf' || echo "সতর্কতা: PDF আসছে না বলে মনে হচ্ছে। এই লাইনটি আমাকে পাঠান।"
done

step "শেষ"
echo "ব্রাউজারে https://snlms.com নতুন করে খুলুন (Ctrl+F5) এবং দেখুন:"
echo "  - উপরের মেনুতে 'মূল্য-তালিকা PDF' (বড় স্ক্রিনে) আর মডিউলের অংশে PDF-এর লিংক"
echo "  - লিংকে চাপলে PDF নামে, দাম: সব মডিউল মাসে ৳৫,০০০, মূল প্যাকেজ ৳১,৯২০"
echo "  - বেতন -> নতুন রানে 'পরিপূরক' ধরন: মাসের নিয়মিত বেতন অনুমোদনের আগে চাইলে আটকাবে (এটাই ঠিক)"
echo "কিছু ভুল হলে backup আছে: $BK  (নিজে restore করবেন না, আমাকে জানান)"
