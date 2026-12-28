#!/usr/bin/env bash
# ফোনে push পাঠানোর চাবি (Firebase service account-এর JSON ফাইল) লাইভ সার্ভারে বসানো। PUSH.1 লাইভে যাওয়ার পরে একবার চালাবেন;
# চাবি বদলালে আবার। WSL-এ, ফাইল থেকে চালাতে হবে, pipe করে নয়:
#   cd "/mnt/e/Projects/School Management"
#   tr -d '\r' < owner/set-push-key.sh > ~/set-push-key.sh
#   bash ~/set-push-key.sh "/mnt/c/Users/<আপনার নাম>/Downloads/<ফাইলের নাম>.json"
#
# যা করে: ফাইলটি ঠিক কি না দেখে -> server-এর নিজের storage-এ রাখে (volume api_storage, storage/app/secrets/firebase.json; api,
# queue-worker ও scheduler তিনটিই এটি পড়ে, নতুন deploy-এ থাকে, ওয়েব থেকে খোলা যায় না) -> api/.env.production-এ FCM_PROJECT_ID ও
# FCM_CREDENTIALS বসায় -> তিনটি container নতুন করে চালু করে -> Google চাবিটি মানে কি না দেখে। কোনো push পাঠায় না।
# ডেটাবেস বা docker-compose ফাইল বদলায় না। চাবি, password বা .env-এর লেখা দেখায় না।
set -euo pipefail

ENVF=api/.env.production
DEST=/var/www/api/storage/app/secrets/firebase.json
dc() { docker compose -p sms-local-staging -f docker-compose.prod.yml -f docker-compose.staging.yml "$@"; }
stop() { printf '\nথামানো হলো: %s\n' "$1"; exit 1; }

KEY="${1:-}"
[ -f docker-compose.staging.yml ] && [ -f "$ENVF" ] || stop 'আগে লিখুন: cd "/mnt/e/Projects/School Management"'
[ -n "$KEY" ] && [ -f "$KEY" ] || stop "JSON ফাইলটি পাওয়া যায়নি। ফাইলের পুরো ঠিকানা উদ্ধৃতি চিহ্নের ভেতরে দিন।"
case "$(realpath "$KEY")" in "$(realpath .)"/*) stop "ফাইলটি প্রজেক্ট ফোল্ডারের ভেতরে আছে। আগে বাইরে সরান (যেমন Downloads), যাতে GitHub-এ চলে না যায়।" ;; esac

echo "১. ফাইল দেখা"
# চাবির কোনো অংশ ছাপা হয় না, শুধু project-এর নাম
PROJECT="$(dc exec -T api php -r '$k = json_decode(stream_get_contents(STDIN), true);
  if (($k["type"] ?? "") !== "service_account" || empty($k["client_email"]) || !openssl_pkey_get_private((string) ($k["private_key"] ?? ""))) exit(1);
  echo $k["project_id"] ?? "";' < "$KEY")" || stop "এটি Firebase service account-এর চাবি নয় (google-services.json দিলে হবে না), বা api চলছে না।"
[[ "$PROJECT" =~ ^[a-z0-9-]+$ ]] || stop "ফাইলে project-এর নাম নেই।"
echo "project: $PROJECT"

echo "২. ফাইল server-এ রাখা"
dc exec -T -u root api sh -c "umask 077; mkdir -p '${DEST%/*}' && cat > '$DEST.new' && mv '$DEST.new' '$DEST' && chown -R www-data:www-data '${DEST%/*}' && chmod 700 '${DEST%/*}' && chmod 600 '$DEST'" < "$KEY"

echo "৩. সেটিং বসানো"
TMP="$(mktemp)"; trap 'rm -f "$TMP"' EXIT
# grep: ফাইলে শুধু এই দুই লাইন থাকলে কিছু না পেয়ে 1 দেয়, সেটি ভুল নয়
{ grep -vE '^(FCM_PROJECT_ID|FCM_CREDENTIALS|FCM_SERVER_KEY)=' "$ENVF" || [ $? = 1 ]; } > "$TMP"
[ -z "$(tail -c 1 "$TMP")" ] || echo >> "$TMP"
printf 'FCM_PROJECT_ID=%s\nFCM_CREDENTIALS=%s\n' "$PROJECT" "$DEST" >> "$TMP"
cat "$TMP" > "$ENVF"

echo "৪. api, queue-worker, scheduler নতুন সেটিংয়ে চালু (আধা মিনিটের মতো সাইট থামতে পারে)"
dc up -d --no-deps --force-recreate api queue-worker scheduler </dev/null
dc exec -T api sh -c 'for i in $(seq 180); do grep -q php-fpm /proc/1/comm && exit 0; sleep 1; done; exit 1' </dev/null || stop "api চালু হয়নি। এই লেখাটুকু আমাকে পাঠান।"

echo "৫. যাচাই"
for s in api queue-worker; do
  R="$(dc exec -T "$s" php artisan push:check </dev/null)" || { echo "$R"; stop "$s থেকে যাচাই ঠিক হয়নি। উপরের লেখাটুকু আমাকে পাঠান।"; }
  echo "$s: $R"
done
echo
echo "সব ঠিক আছে। এখন অ্যাডমিন হয়ে SMS সেটিং পাতায় \"ফোনে পুশ চালু\" করুন।"
echo "Downloads-এর JSON ফাইলটি এখন মুছে ফেলতে পারেন; লাগলে Firebase থেকে নতুন চাবি নেওয়া যায়।"
