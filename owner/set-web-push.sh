#!/usr/bin/env bash
# ব্রাউজারে পুশের চারটি মান লাইভ সার্ভারে বসানো (D378, WPUSH.2)। WPUSH.2 লাইভে যাওয়ার পরে একবার চালাবেন; মান বদলালে আবার।
# WSL-এ, ফাইল থেকে চালাতে হবে, pipe করে নয়:
#   cd "/mnt/e/Projects/School Management"
#   tr -d '\r' < owner/set-web-push.sh > ~/set-web-push.sh
#   bash ~/set-web-push.sh
#
# মানগুলো গোপন নয় (প্রতিটি ব্রাউজারে যায়), পাবেন Firebase console-এ, Project settings-এর ভেতরে:
#   General -> Your apps -> Web app (না থাকলে "</>" চেপে বানান; Hosting ও Analytics লাগবে না): apiKey, appId, messagingSenderId
#   Cloud Messaging -> Web configuration -> Web Push certificates -> Generate key pair: "Key pair" ঘরের লেখা
# "Private key" নামের কিছু এখানে দেবেন না। আগে owner/set-push-key.sh চালানো থাকতে হবে।
#
# যা করে: মানগুলোর গঠন মেলায় -> api/.env.production-এ চারটি লাইন বসায় -> শুধু api নতুন করে চালু করে -> যাচাই। কোনো বার্তা পাঠায় না।
set -euo pipefail

ENVF=api/.env.production
dc() { docker compose -p sms-local-staging -f docker-compose.prod.yml -f docker-compose.staging.yml "$@"; }
stop() { printf '\nথামানো হলো: %s\n' "$1"; exit 1; }

[ -f docker-compose.staging.yml ] && [ -f "$ENVF" ] || stop 'আগে লিখুন: cd "/mnt/e/Projects/School Management"'
grep -qE '^FCM_PROJECT_ID=.+' "$ENVF" || stop "আগে owner/set-push-key.sh চালান।"

ask() {   # ask <নাম> <গঠন>
  local v
  read -r -p "$1: " v
  v="$(printf '%s' "$v" | tr -d ' "'\'',\r')"
  [[ "$v" =~ $2 ]] || stop "$1 ঠিক মনে হচ্ছে না। আবার কপি করে শুরু থেকে চালান।"
  REPLY="$v"
}
echo "১. চারটি মান একে একে বসিয়ে Enter চাপুন"
ask "apiKey" '^AIza[0-9A-Za-z_-]{30,50}$';                        API_KEY="$REPLY"
ask "appId" '^[0-9]+:[0-9]+:web:[0-9a-f]+$';                      APP_ID="$REPLY"
ask "messagingSenderId" '^[0-9]{6,20}$';                          SENDER="$REPLY"
ask "Web Push certificate-এর Key pair" '^B[0-9A-Za-z_-]{86}$';     VAPID="$REPLY"
[[ "$APP_ID" == *":$SENDER:web:"* ]] || stop "appId ও messagingSenderId এক প্রজেক্টের নয়।"

echo "২. সেটিং বসানো"
TMP="$(mktemp)"; trap 'rm -f "$TMP"' EXIT
{ grep -vE '^FCM_WEB_(API_KEY|APP_ID|SENDER_ID|VAPID_KEY)=' "$ENVF" || [ $? = 1 ]; } > "$TMP"
[ -z "$(tail -c 1 "$TMP")" ] || echo >> "$TMP"
printf 'FCM_WEB_API_KEY=%s\nFCM_WEB_APP_ID=%s\nFCM_WEB_SENDER_ID=%s\nFCM_WEB_VAPID_KEY=%s\n' "$API_KEY" "$APP_ID" "$SENDER" "$VAPID" >> "$TMP"
cat "$TMP" > "$ENVF"

echo "৩. api নতুন সেটিংয়ে চালু (আধা মিনিটের মতো সাইট থামতে পারে)"
dc up -d --no-deps --force-recreate api </dev/null
dc exec -T api sh -c 'for i in $(seq 180); do grep -q php-fpm /proc/1/comm && exit 0; sleep 1; done; exit 1' </dev/null || stop "api চালু হয়নি। এই লেখাটুকু আমাকে পাঠান।"

echo "৪. যাচাই"
R="$(dc exec -T api php -r 'require "vendor/autoload.php"; $a = require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
  echo app(App\Services\Push\FcmClient::class)->web() ? "READY" : "EMPTY";' </dev/null)"
[[ "$R" == *READY* ]] || stop "সার্ভার মানগুলো পায়নি। এই লেখাটুকু আমাকে পাঠান।"
echo
echo "সব ঠিক আছে। এখন লগইন করে ঘণ্টা -> \"সব দেখুন\" পাতায় \"এই ব্রাউজারে চালু করুন\" চাপুন।"
