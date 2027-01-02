#!/usr/bin/env bash
# লাইভ সার্ভারে (WSL-এর sms-local-staging) নতুন কোড নেওয়ার স্থায়ী স্ক্রিপ্ট: সব কাজের জন্য এই একটিই।
#
# আগে Windows PowerShell-এ প্রজেক্ট ফোল্ডারে `git pull` করুন। তারপর WSL-এ (ফাইল থেকে চালাতে হবে, pipe করে নয়):
#   cd "/mnt/e/Projects/School Management"
#   tr -d '\r' < owner/deploy-live.sh > ~/deploy-live.sh
#   bash ~/deploy-live.sh <commit>                              <- কোনো migration চলার কথা না থাকলে
#   bash ~/deploy-live.sh <commit> <migration> [<migration>...] <- যে যে migration চলার কথা, সবগুলোর নাম
#
#   <commit>    যে commit লাইভে যাওয়ার কথা (৭ অক্ষর বা বেশি), যেমন e3763630
#   <migration> পুরো নাম, বা শুধু সামনের তারিখ-নম্বর, যেমন 2027_01_23_000001
#
# যা না মিললে লাইভে কিছু বদলানোর আগেই থামে: commit, commit-এর বাইরের বদল, বাকি migration-এর নাম, backup।
# ধাপ: কোড মেলানো -> নতুন api image -> বাকি migration মেলানো ও আপনার অনুমতি -> ডেটাবেস backup
# -> api / queue-worker / scheduler নতুন কোডে -> migration -> নির্দেশিকার লেখা -> cache পরিষ্কার -> frontend build -> যাচাই -> Docker-এর পুরনো build cache মোছা।
# সব ঠিক থাকলে exit 0; থেমে গেলে বা কোনো সতর্কতা থাকলে exit 1।
# কোনো password বা .env ফাইল এই স্ক্রিপ্ট দেখায় না।
# কোনো কাজের আলাদা এককালীন ধাপ থাকলে সেটি এখানে নেই; সেই কাজের সঙ্গে আলাদা করে বলা থাকবে।
set -euo pipefail

SITE=https://snlms.com          # মূল সাইট
SCHOOL=https://ips.snlms.com    # একটি প্রতিষ্ঠানের সাইট
LIVE_PATHS=(api frontend infra docker-compose.prod.yml docker-compose.staging.yml owner/deploy-live.sh)   # যা থেকে লাইভ তৈরি হয়

# WSL থেকে Windows ড্রাইভের রিপোজিটরি পড়তে (শুধু এই কমান্ডগুলোর জন্য, কোনো সেটিং বদলায় না); Windows-এর CRLF বা file-permission-কে বদল ধরা হয় না
G=(git --no-optional-locks -c safe.directory='*' -c core.autocrlf=input -c core.safecrlf=false -c core.filemode=false)
# </dev/null: নইলে docker আপনার লেখা yes নিজে পড়ে ফেলে
dc() { docker compose -p sms-local-staging -f docker-compose.prod.yml -f docker-compose.staging.yml "$@" </dev/null; }

LIVE=0; ENDED=0; BK=""; WARN=()
step() { printf '\n==== %s ====\n' "$1"; }
state() {
  if [ "$LIVE" = 0 ]; then echo "লাইভ সাইটে কিছু বদলানো হয়নি।"
  else echo "নতুন কোড লাইভে যাওয়া শুরু হয়েছিল, কিন্তু সব ধাপ শেষ হয়নি। উপরের লেখাটুকু আমাকে পাঠান।"; echo "backup আছে: $BK  (নিজে restore করবেন না)"; fi
}
stop() { printf '\nথামানো হলো: %s\n' "$1"; shift; [ $# = 0 ] || printf '%s\n' "$@"; state; ENDED=1; exit 1; }
warn() { WARN+=("$1"); echo "সতর্কতা: $1"; }
trap 'c=$?; if [ "$c" != 0 ] && [ "$ENDED" = 0 ]; then printf "\nমাঝপথে থেমে গেছে (exit %s)।\n" "$c"; state; fi' EXIT

# ---------------------------------------------------------------- ১
step "১. কোড মেলানো"
SELF="$(realpath "$0" 2>/dev/null || true)"
cd "$("${G[@]}" rev-parse --show-toplevel 2>/dev/null || pwd)"   # প্রজেক্ট ফোল্ডার থেকেই চালাতে হবে
[ -f owner/deploy-live.sh ] && [ -f docker-compose.staging.yml ] || stop "এটি প্রজেক্ট ফোল্ডার নয়।" 'আগে লিখুন: cd "/mnt/e/Projects/School Management"'
HEAD="$("${G[@]}" rev-parse HEAD)"
TITLE="$("${G[@]}" log -1 --format='%h  %s')"
echo "এই ফোল্ডারের commit: $TITLE"

[ -f "$SELF" ] || stop "স্ক্রিপ্টটি ফাইল থেকে চালাতে হবে, pipe করে নয়।"
tr -d '\r' < owner/deploy-live.sh | cmp -s - "$SELF" || stop "স্ক্রিপ্টের পুরোনো কপি চলছে।" "আগে নতুন কপি নিন:" "  tr -d '\\r' < owner/deploy-live.sh > ~/deploy-live.sh"

COMMIT="$(printf '%s' "${1:-}" | tr 'A-F' 'a-f')"
[[ "$COMMIT" =~ ^[0-9a-f]{7,40}$ ]] || stop "কোন commit লাইভে যাবে তা বলা হয়নি।" "এভাবে চালান: bash ~/deploy-live.sh <commit> [migration-এর নাম...]"
shift
WANT=()
for m in "$@"; do
  m="${m%.php}"
  [[ "$m" =~ ^[0-9]{4}_[0-9]{2}_[0-9]{2}_[0-9]{6}(_[A-Za-z0-9_]+)?$ ]] || stop "'$m' কোনো migration-এর নাম নয়।" "নাম এমন হয়: 2027_01_23_000001 বা 2027_01_23_000001_create_gallery_tables"
  WANT+=("$m")
done

case "$HEAD" in
  "$COMMIT"*) echo "বলা commit-এর সঙ্গে মিলেছে: $COMMIT" ;;
  *) stop "লাইভে যাওয়ার কথা $COMMIT, কিন্তু ফোল্ডারে আছে ${HEAD:0:8}।" "নতুন কোড না এসে থাকলে Windows PowerShell-এ git pull করুন, তারপর আবার চালান।" ;;
esac
# ফাইলের লেখা মেলানো হয় (diff), তারিখ বা আকার নয় (status): নইলে Windows-এর ফাইল না বদলালেও "বদলেছে" দেখাতে পারে
echo "ফাইলগুলো commit-এর সঙ্গে মেলানো হচ্ছে (এক-দুই মিনিট লাগতে পারে)..."
differs() { "${G[@]}" -c core.quotePath=false diff --name-only HEAD -- "${LIVE_PATHS[@]}"; }
CHANGED="$(differs)"
if [ -n "$CHANGED" ]; then
  # WSL কখনো Windows-এর ফাইলের পুরোনো কপি মনে রাখে, তখন না বদলালেও "মেলে না" দেখায়। ধরা পড়া ফাইলগুলোর সেই কপি ছেড়ে
  # (iflag=nocache count=0: ফাইল পড়ে না, বদলায়ও না) একবার আবার মেলানো হয়; সত্যিই বদলালে তবু থামবে।
  echo "কিছু ফাইল মেলেনি; WSL-এর মনে রাখা পুরোনো কপি ছেড়ে আবার মেলানো হচ্ছে..."
  while IFS= read -r f; do [ ! -f "$f" ] || dd if="$f" iflag=nocache count=0 status=none || true; done <<< "$CHANGED"
  CHANGED="$(differs)"
fi
[ -z "$CHANGED" ] || stop "ফোল্ডারের এই ফাইলগুলো commit-এর সঙ্গে মেলে না; বদলগুলো লাইভে চলে যেত:" "$(printf '%s\n' "$CHANGED" | sed -n '1,20s/^/  /p')" "এই তালিকাটি আমাকে পাঠান।"
echo "commit-এর বাইরে কোনো বদল নেই।"

# ---------------------------------------------------------------- ২
step "২. নতুন api image তৈরি (চলমান সাইট এখনো পুরনো কোডেই থাকবে; কয়েক মিনিট লাগতে পারে)"
dc build api

# ---------------------------------------------------------------- ৩
step "৩. কোন migration বাকি আছে"
# COLUMNS: লম্বা নাম যেন কেটে না যায়। তালিকা পড়া না গেলে "কিছু বাকি নেই" ধরা হয় না, থামে।
OUT="$(dc run --rm --no-deps -T -u www-data -e COLUMNS=200 api php artisan migrate:status --pending 2>&1 </dev/null)" || stop "কোন migration বাকি তা জানা যায়নি। এই লেখাটুকু আমাকে পাঠান:" "$OUT"
mapfile -t PENDING < <(printf '%s\n' "$OUT" | grep -oE '[0-9]{4}_[0-9]{2}_[0-9]{2}_[0-9]{6}_[A-Za-z0-9_]+' | sort -u)
[ "${#PENDING[@]}" -gt 0 ] || [[ "$OUT" == *"No pending migrations"* ]] || stop "কোন migration বাকি তা জানা যায়নি। এই লেখাটুকু আমাকে পাঠান:" "$OUT"

BAD=0
[ "${#PENDING[@]}" -gt 0 ] || echo "কোনো migration বাকি নেই।"
for p in ${PENDING[@]+"${PENDING[@]}"}; do
  told=""
  for w in ${WANT[@]+"${WANT[@]}"}; do if [ "$p" = "$w" ] || [ "${p:0:17}" = "$w" ]; then told=1; fi; done
  if [ -n "$told" ]; then echo "বাকি: $p  (বলা ছিল)"; else echo "বাকি: $p  (বলা ছিল না)"; BAD=1; fi
done
for w in ${WANT[@]+"${WANT[@]}"}; do
  n=0
  for p in ${PENDING[@]+"${PENDING[@]}"}; do if [ "$p" = "$w" ] || [ "${p:0:17}" = "$w" ]; then n=$((n+1)); fi; done
  if [ "$n" = 0 ]; then
    BAD=1
    if compgen -G "api/database/migrations/$w*.php" >/dev/null; then echo "বলা ছিল: $w  (এটি আগেই চলেছে, আর বাকি নেই)"; else echo "বলা ছিল: $w  (এই কোডে এমন migration নেই)"; fi
  elif [ "$n" -gt 1 ]; then BAD=1; echo "বলা ছিল: $w  (এই নম্বরে $n টি migration বাকি; পুরো নাম বলুন)"; fi
done
[ "$BAD" = 0 ] || stop "বাকি migration আর বলা নাম মেলেনি।" "উপরের তালিকাটি আমাকে পাঠান। কোন কোন migration চলার কথা তা নিশ্চিত হলে সেই নামগুলো দিয়ে আবার চালান।" \
  "(আগের বার migration চলার পর মাঝপথে থেমে গিয়ে থাকলে, এবার \"আগেই চলেছে\" লেখা নামগুলো বাদ দিয়ে চালান।)"
echo "যা বলা ছিল তার সঙ্গে মিলেছে।"

# git-এ নেই এমন বাড়তি ফাইল (সেটিংসের .env বাদে): থামায় না, শুধু অনুমতির আগে দেখায়
EXTRA="$("${G[@]}" ls-files --others --exclude-standard --exclude='.env*' -- api frontend)"
[ -z "$EXTRA" ] || printf '%s\n' "" "মনে রাখুন: এই ফাইলগুলো commit-এ নেই, কিন্তু ফোল্ডারে আছে বলে সঙ্গে যাবে:" "$(printf '%s\n' "$EXTRA" | sed -n '1,20s/^/  /p')" ""
read -r -p "লাইভে নেবেন? (yes লিখে Enter, অন্য কিছু = থামুন): " ANSWER || ANSWER=""
[ "$ANSWER" = "yes" ] || stop "yes লেখা হয়নি।"

# ---------------------------------------------------------------- ৪
step "৪. ডেটাবেস backup (~/sms-backups ফোল্ডারে, শুধু আপনার কম্পিউটারে থাকে)"
mkdir -p "$HOME/sms-backups"
BK="$HOME/sms-backups/before-${HEAD:0:8}-$(date +%Y%m%d-%H%M%S).sql"
# mysqldump শেষ লাইনে "Dump completed" লেখে; না থাকলে backup অসম্পূর্ণ
if ! dc exec -T mysql sh -c 'exec mysqldump --single-transaction --routines -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' > "$BK" 2>/dev/null || ! tail -n 1 "$BK" | grep -q '^-- Dump completed'; then
  rm -f "$BK"; stop "backup নেওয়া যায়নি।"
fi
echo "backup: $BK ($(du -h "$BK" | cut -f1))"

# ---------------------------------------------------------------- ৫
step "৫. api, queue-worker, scheduler নতুন কোডে চালু"
# লগ এখন volume-এ থাকে, deploy-এ মোছে না: এখনকার শেষ কোথায় তা টুকে রাখা হয়, যাচাইয়ে শুধু তার পরের লেখা দেখা হবে
dc run --rm --no-deps -T -u www-data --entrypoint sh api -c 'cd storage/logs && rm -f .seen && for f in *.log; do [ ! -f "$f" ] || echo "$(wc -c < "$f") $f" >> .seen; done' || warn "আগের লগের শেষ টুকে রাখা যায়নি; নিচের লগে আগের ত্রুটিও থাকতে পারে।"
LIVE=1
dc up -d --no-deps --force-recreate api queue-worker scheduler
# নতুন api আগে নিজের সেটিং তৈরি করে, তারপর php-fpm চালু করে; তার আগে migration শুরু হয় না
dc exec -T api sh -c 'for i in $(seq 180); do grep -q php-fpm /proc/1/comm && exit 0; sleep 1; done; exit 1' || { dc logs --tail 30 api; stop "নতুন api চালু হয়নি।"; }
echo "নতুন api চালু হয়েছে।"
# সাইট, queue-worker ও scheduler সবাই www-data; আগে root-এর নামে লেখা ফাইল থাকলে তারা পড়তে বা মুছতে পারে না
dc exec -T -u root api chown -R www-data:www-data storage

step "৬. migration"
dc exec -T -u www-data api php artisan migrate --force

step "৬ক. নির্দেশিকার লেখা (সুপার অ্যাডমিনের বদলানো লেখা ছোঁয় না)"
dc exec -T -u www-data api php artisan db:seed --class=PageGuideSeeder --force
dc exec -T -u www-data api php artisan db:seed --class=CashBookGuideSeeder --force

step "৬খ. শিক্ষার্থীর পাসওয়ার্ড (যাদের পাসওয়ার্ড এখনো আইডি, শুধু তারা নতুনটি পায়; আবার চালালে ক্ষতি নেই)"
dc exec -T -u www-data api php artisan students:issue-passwords </dev/null

step "৭. storage-এর মালিক ঠিক করা ও cache পরিষ্কার"
dc exec -T -u root api chown -R www-data:www-data storage
dc exec -T -u www-data api php artisan cache:clear
dc exec -T -u www-data api php artisan route:clear
# ওয়েবসাইটের ছবি nginx নিজে দেয় (docker-compose.prod.yml, D293); api-র দিকের লিংকও এখানে নিশ্চিত করা হয়
dc exec -T -u root api php artisan storage:link --force || warn "api-র storage link হয়নি।"

step "৮. frontend নতুন করে build (২-৪ মিনিট)"
dc up -d --build --force-recreate --no-deps frontend-build
CODE="$(docker wait "$(dc ps -aq frontend-build)" </dev/null)"
if [ "$CODE" != 0 ]; then
  dc logs --tail 30 frontend-build
  stop "frontend build হয়নি (exit $CODE)। সাইটের পাতা আগের মতোই আছে, কিন্তু server নতুন কোডে চলছে।"
fi
echo "frontend build সফল।"

step "৯. nginx নতুন সেটিংয়ে চালু"
dc up -d --no-deps --force-recreate nginx
sleep 3
if ! dc exec -T nginx nginx -t 2>&1; then dc logs --tail 30 nginx; stop "nginx-এর সেটিং ঠিক নেই।"; fi

# ---------------------------------------------------------------- ১০
step "১০. যাচাই"
# পাতা: চালু হতে একটু সময় লাগতে পারে, তাই কয়েকবার দেখা হয়
page() {
  local got=""
  for _ in 1 2 3 4 5; do
    got="$(curl -s -o /dev/null --max-time 15 -w '%{http_code}' "$1" || true)"
    if [ "$got" = "$2" ]; then echo "ঠিক আছে: $3 ($1 -> $got)"; return; fi
    sleep 3
  done
  warn "$3: $1 থেকে $2 আসার কথা, এসেছে $got"
}
page "$SITE/" 200 "মূল সাইট"
page "$SCHOOL/" 200 "প্রতিষ্ঠানের হোম পাতা"
page "$SCHOOL/login" 200 "লগইন পাতা"
page "$SCHOOL/api/v1/health" 200 "server, ডেটাবেস ও redis"
page "$SCHOOL/api/v1/students" 401 "লগইন ছাড়া তথ্য দেয় না"

# build: সাইট যে পাতা দিচ্ছে তাতে এইমাত্র তৈরি ফাইলের নাম আছে কি না
JS="$(dc exec -T nginx cat /var/www/frontend/dist/index.html | grep -oE '/assets/[A-Za-z0-9_.-]+\.js' | sed -n 1p || true)"
if [ -z "$JS" ]; then warn "নতুন build-এর index.html পড়া যায়নি"
else
  page "$SCHOOL$JS" 200 "নতুন build-এর ফাইল"
  for u in "$SITE/" "$SCHOOL/" "$SCHOOL/login"; do
    HTML="$(curl -s --max-time 15 "$u" || true)"
    case "$HTML" in *"$JS"*) echo "ঠিক আছে: $u নতুন build দেখাচ্ছে" ;; *) warn "$u নতুন build দেখাচ্ছে না" ;; esac
  done
fi

LEFT="$(dc exec -T -u www-data api php artisan migrate:status --pending 2>&1 || true)"
if [[ "$LEFT" == *"No pending migrations"* ]]; then echo "ঠিক আছে: কোনো migration বাকি নেই"; else warn "এখনো migration বাকি দেখাচ্ছে"; fi

# queue-worker ও scheduler যে ফাইল লেখে, সাইট তা পড়তে পারে কি না (নইলে ZIP-এর যাচাইয়ের পাতা খোলে না)
APP='require "vendor/autoload.php"; $a = require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $d = Illuminate\Support\Facades\Storage::disk("private"); '
for s in queue-worker scheduler; do
  f="deploy-check/$s/x.txt"
  if dc exec -T "$s" php -r "$APP exit(\$d->put('$f', 'ok') ? 0 : 1);" && dc exec -T -u www-data api php -r "$APP exit(\$d->get('$f') === 'ok' && \$d->deleteDirectory('deploy-check') ? 0 : 1);"; then
    echo "ঠিক আছে: $s-এর লেখা ফাইল সাইট পড়তে ও মুছতে পারে"
  else warn "$s-এর লেখা ফাইল সাইট পড়তে পারছে না"; fi
done

for s in api queue-worker scheduler nginx mysql redis; do
  ids="$(dc ps -aq "$s" || true)"; bad=""; [ -n "$ids" ] || bad="নেই"
  for id in $ids; do
    read -r now again < <(docker inspect -f '{{.State.Status}} {{.RestartCount}}' "$id" </dev/null || echo "অজানা 0") || true
    [ "$now" = running ] || bad="$now"
    # mysql ও redis আগে থেকে চলছে, তাদের সংখ্যা আগের দিনেরও হতে পারে; বাকিগুলো এইমাত্র নতুন তৈরি
    case "$s" in mysql|redis) ;; *) [ "$again" -lt 2 ] || bad="$again বার বন্ধ হয়ে আবার চালু হয়েছে" ;; esac
  done
  if [ -z "$bad" ]; then echo "ঠিক আছে: $s চলছে"; else warn "$s ঠিকমতো চলছে না ($bad)"; fi
done

# লগ: storage/logs সবার একটিই, সেখান থেকে শুধু এই deploy-এর পরের লেখা (ধাপ ৫-এ টুকে রাখা জায়গার পর); container-এর নিজের লগ এইমাত্র নতুন। মানুষের তথ্য থাকতে পারে এমন অংশ বাদ দিয়ে দেখানো হয়।
logs() {
  local s id
  for s in server api queue-worker scheduler; do
    { if [ "$s" = server ]; then dc exec -T api sh -c 'cd storage/logs && for f in *.log; do [ ! -f "$f" ] || tail -c +$(( $(sed -n "s/ $f\$//p" .seen 2>/dev/null || echo 0) + 1 )) "$f"; done' 2>/dev/null || true
      else for id in $(dc ps -aq "$s"); do docker logs "$id" 2>&1 </dev/null; done; fi; } \
      | grep -aE '[A-Za-z]\.(ERROR|CRITICAL|ALERT|EMERGENCY): |PHP (Fatal|Parse) error|^\[[^]]*\] (ERROR|ALERT): ' | sed "s/^/$s: /" || true
  done
  # nginx: শুধু api-র সঙ্গে সমস্যা; bot-এর হারানো ফাইল চাওয়া (404) বা লগইনের সীমা ত্রুটি নয়
  dc exec -T nginx cat /var/log/nginx/schoolapp_error.log 2>/dev/null | grep -aE '\[error\].*(upstream|FastCGI|resolved)|\[(crit|alert|emerg)\]' | sed 's/^/nginx: /' || true
}
clean() {
  sed -E -e 's/ \((Connection|SQL): .*//' -e 's/ \{".*//' -e "s/(entry|value:?) '[^']*'/\1 '***'/g" -e 's/, (client|server|request): .*//' \
    -e 's/[[:alnum:]._%+-]+@[[:alnum:].-]+/***/g' -e 's/[0-9]{7,}/***/g' | while IFS= read -r line; do printf '      %s\n' "${line:0:300}"; done
}
ERR="$(logs)"
if [ -z "$ERR" ]; then echo "ঠিক আছে: server-এর লগে কোনো ত্রুটি নেই"
else
  warn "server-এর লগে $(printf '%s\n' "$ERR" | wc -l | tr -d ' ') টি ত্রুটি আছে; শেষ কয়েকটি:"$'\n'"$(printf '%s\n' "$ERR" | tail -5 | clean)"
fi

# ---------------------------------------------------------------- ১১
step "১১. Docker-এর পুরনো build cache মোছা"
# প্রতিবার build-এ কয়েক GB জমে C ড্রাইভ ভরে যায়। শুধু অব্যবহৃত build cache মোছে; image, container, volume (ডেটাবেস, ছবি) ছোঁয় না।
# না হলেও লাইভের কোনো ক্ষতি নেই, তাই এটি সতর্কতা নয় ও exit code বদলায় না।
if FREED="$(timeout 300 docker builder prune -f </dev/null 2>&1)"; then printf '%s\n' "$FREED" | tail -n 1
else echo "cache মোছা যায়নি; সাইটের কোনো সমস্যা নেই, পরের বার আবার চেষ্টা হবে।"; fi

# ----------------------------------------------------------------
step "শেষ"
echo "লাইভে আছে: $TITLE"
if [ "${#PENDING[@]}" -gt 0 ]; then printf 'migration চলেছে: %s\n' "${PENDING[@]}"; else echo "migration: এবার কোনোটি ছিল না"; fi
echo "backup: $BK  (নিজে restore করবেন না)"
if [ "${#WARN[@]}" = 0 ]; then echo "সব যাচাই ঠিক আছে। ব্রাউজারে দেখার সময় Ctrl+F5 চাপুন।"
else
  echo; echo "লাইভে গেছে, কিন্তু ${#WARN[@]} টি সতর্কতা আছে। এই অংশটুকু আমাকে পাঠান:"; printf '  - %s\n' "${WARN[@]}"
  ENDED=1; exit 1
fi
