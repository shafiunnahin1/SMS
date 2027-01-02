#!/usr/bin/env bash
# owner/deploy-live.sh-এর টেস্ট। আসল docker, সাইট বা ডেটাবেস ছোঁয় না: অস্থায়ী ফোল্ডারে নকল docker, curl ও sleep দিয়ে চলে।
#   bash owner/tests/deploy-live.test.sh
# Windows ফোল্ডারে (WSL থেকে) ফাইলগুলো CRLF; তখন প্রজেক্ট ফোল্ডারে দাঁড়িয়ে:
#   bash <(tr -d '\r' < owner/tests/deploy-live.test.sh)
set -uo pipefail
R="$(dirname "$0")/../.."; [ -f "$R/owner/deploy-live.sh" ] || R=.   # run through tr it has no folder of its own: then the current one
cd "$R" && [ -f owner/deploy-live.sh ] || { echo "প্রজেক্ট ফোল্ডার থেকে চালান।"; exit 1; }
D="$(mktemp -d)"; T="${D:?}/deploy-live-test"; trap 'rm -rf "${D:?}/deploy-live-test"; rmdir "$D"' EXIT
mkdir -p "$T/bin" "$T/repo/owner" "$T/repo/api/database/migrations" "$T/repo/frontend"

# ---- a small project folder with two commits (always starts without CR, also when this runs from a Windows folder)
for f in docker-compose.prod.yml docker-compose.staging.yml owner/deploy-live.sh; do tr -d '\r' < "$f" > "$T/repo/$f"; done
printf 'one\ntwo\n' > "$T/repo/frontend/app.js"
for m in 2027_01_01_000001_old_one 2027_02_01_000001_add_first 2027_02_01_000002_add_second 2027_02_02_000001_twin_a 2027_02_02_000001_twin_b; do printf '<?php\n' > "$T/repo/api/database/migrations/$m.php"; done
g() { git -C "$T/repo" -c user.name=t -c user.email=t@example.invalid -c commit.gpgsign=false "$@"; }
g init -q; g add -A; g commit -qm "first"; g commit -q --allow-empty -m "the new code"
SHA="$(g rev-parse HEAD)"; OLD="$(g rev-parse HEAD~1)"

# ---- fake docker: writes every call down and answers from the files in $T; it also tries to read stdin, as the real one does
cat > "$T/bin/docker" <<'FAKE'
#!/usr/bin/env bash
if IFS= read -r -t 0.05 x && [ -n "$x" ]; then echo "ATE-THE-ANSWER $x" >> "$T/calls"; fi
a="$*"; a="${a#compose -p sms-local-staging -f docker-compose.prod.yml -f docker-compose.staging.yml }"
echo "$a" >> "$T/calls"
case "$a" in
  run*'migrate:status --pending')                     cat "$T/pending"; exit "$(cat "$T/pending.code")" ;;
  'exec -T -u www-data api php artisan migrate:status --pending') cat "$T/left" ;;
  'exec -T -u www-data api php artisan migrate --force') exit "$(cat "$T/migrate.code")" ;;
  *mysqldump*)                                        cat "$T/dump"; exit "$(cat "$T/dump.code")" ;;
  'ps -aq '*)                                         echo "id-${a##* }" ;;
  'wait id-frontend-build')                           cat "$T/build.code" ;;
  'logs --tail 30 frontend-build')                    echo "vite: the build error" ;;
  'inspect -f {{.State.Status}} {{.RestartCount}} id-queue-worker') cat "$T/worker" ;;
  'inspect -f {{.State.Status}} {{.RestartCount}} id-mysql')        echo "running 7" ;;
  'inspect -f {{.State.Status}} {{.RestartCount}} '*)               echo "running 0" ;;
  'exec -T api sh -c for i'*)                         exit "$(cat "$T/start.code")" ;;
  'logs --tail 30 api')                               echo "php: why it does not start" ;;
  *'cat /var/www/frontend/dist/index.html')           echo '<script type="module" crossorigin src="/assets/index-NEW_1-x.js"></script>' ;;
  'exec -T api sh -c cd storage/logs '*)              cat "$T/laravel.log" ;;
  'exec -T -u www-data api php -r '*)                 exit "$(cat "$T/read.code")" ;;
  *schoolapp_error.log)                               cat "$T/nginx.log" ;;
esac
FAKE
# ---- fake curl: the code for the address, or the page itself
cat > "$T/bin/curl" <<'FAKE'
#!/usr/bin/env bash
u=""; for x in "$@"; do case "$x" in https://*) u="$x" ;; esac; done
case "$*" in
  *http_code*) case "$u" in */api/v1/students) cat "$T/guest" ;; */login) cat "$T/login" ;; *) printf 200 ;; esac ;;
  *) echo "<html><script src=\"/assets/$(cat "$T/served").js\"></script></html>" ;;
esac
FAKE
printf '#!/bin/sh\n' > "$T/bin/sleep"; chmod +x "$T/bin/"*
export T

N=0; BAD=0
# every test gets its own empty home folder, and starts from "nothing waiting, everything well"
t() {
  NAME="$1"; N=$((N+1)); H="$T/home$N"; ANSWER=yes; mkdir "$H"; tr -d '\r' < "$T/repo/owner/deploy-live.sh" > "$H/deploy-live.sh"; : > "$T/calls"
  printf '\n   INFO  No pending migrations.  \n' > "$T/pending"; cp "$T/pending" "$T/left"; echo 0 > "$T/pending.code"; echo 0 > "$T/migrate.code"; echo 0 > "$T/start.code"
  printf -- '-- MySQL dump\nCREATE TABLE x;\n-- Dump completed on 2027-02-01  1:02:03\n' > "$T/dump"; echo 0 > "$T/dump.code"
  echo 0 > "$T/build.code"; echo 0 > "$T/read.code"; echo "running 0" > "$T/worker"; printf 401 > "$T/guest"; printf 200 > "$T/login"; printf index-NEW_1-x > "$T/served"; : > "$T/laravel.log"; : > "$T/nginx.log"
}
pending() { { printf '\n  Migration name ........ Batch / Status  \n'; printf '  %s ........ Pending  \n' "$@"; } > "$T/pending"; }
run() { ( cd "$T/repo" && printf '%s\n' "$ANSWER" | PATH="$T/bin:$PATH" HOME="$H" bash "$H/deploy-live.sh" "$@" ) > "$T/out" 2>&1; CODE=$?; }

no() { BAD=$((BAD+1)); echo "FAIL $NAME: $1"; tail -25 "$T/out" | sed 's/^/     | /'; }
code() { [ "$CODE" = "$1" ] || no "exit $CODE, expected $1"; }
says() { grep -qF -- "$1" "$T/out" || no "does not say: $1"; }
quiet() { ! grep -qiE -- "$1" "$T/out" || no "should not say: $1"; }
did() { grep -qF -- "$1" "$T/calls" || no "did not run: $1"; }
didnot() { ! grep -qE -- "$1" "$T/calls" || no "should not have run: $1"; }
before() {
  local a b; a="$(grep -nF -- "$1" "$T/calls" | sed -n 1p | cut -d: -f1)"; b="$(grep -nF -- "$2" "$T/calls" | sed -n 1p | cut -d: -f1)"
  if [ -z "$a" ] || [ -z "$b" ] || [ "$a" -ge "$b" ]; then no "'$1' must come before '$2'"; fi
}
nothing()   { [ ! -s "$T/calls" ] || no "docker was called"; says "লাইভ সাইটে কিছু বদলানো হয়নি।"; }   # stopped before docker
untouched() { didnot '^(up|exec) '; says "লাইভ সাইটে কিছু বদলানো হয়নি।"; nobackup; }                    # stopped before the backup
nobackup()  { [ -z "$(ls -A "$H/sms-backups" 2>/dev/null)" ] || no "a backup file was left"; }

# ---- 1. what goes live
t "no commit given";              run;                      code 1; says "কোন commit লাইভে যাবে তা বলা হয়নি।"; nothing
t "the old commit is told";       run "${OLD:0:8}";         code 1; says "লাইভে যাওয়ার কথা ${OLD:0:8}, কিন্তু ফোল্ডারে আছে ${SHA:0:8}।"; nothing
t "too short a commit";           run "${SHA:0:4}";         code 1; nothing
t "a wrong migration name";       run "${SHA:0:8}" gallery; code 1; says "'gallery' কোনো migration-এর নাম নয়।"; nothing
t "a changed file";               echo x >> "$T/repo/frontend/app.js"; run "${SHA:0:8}"; code 1; says "  frontend/app.js"; nothing; g checkout -q -- frontend/app.js
t "an old copy of the script";    echo "# old" >> "$H/deploy-live.sh"; run "${SHA:0:8}"; code 1; says "স্ক্রিপ্টের পুরোনো কপি চলছে।"; nothing
t "piped instead of a file";      ( cd "$T/repo" && PATH="$T/bin:$PATH" HOME="$H" bash -s -- "${SHA:0:8}" < "$H/deploy-live.sh" ) > "$T/out" 2>&1; CODE=$?; code 1; says "ফাইল থেকে চালাতে হবে"; nothing

t "straight from the Windows folder"; sed 's/$/\r/' "$T/repo/owner/deploy-live.sh" > "$H/deploy-live.sh"; run "${SHA:0:8}"; [ "$CODE" != 0 ] || no "exit 0"; [ ! -s "$T/calls" ] || no "docker was called"

# ---- 2. the waiting migrations
t "a migration nobody told";      pending 2027_02_01_000001_add_first; run "${SHA:0:8}"; code 1; says "2027_02_01_000001_add_first  (বলা ছিল না)"; untouched
t "one told, two waiting";        pending 2027_02_01_000001_add_first 2027_02_01_000002_add_second; run "${SHA:0:8}" 2027_02_01_000001; code 1; says "000001_add_first  (বলা ছিল)"; says "000002_add_second  (বলা ছিল না)"; untouched
t "told, but it ran before";      run "${SHA:0:8}" 2027_01_01_000001; code 1; says "এটি আগেই চলেছে"; untouched
t "told, but not in this code";   run "${SHA:0:8}" 2027_09_09_000009; code 1; says "এই কোডে এমন migration নেই"; untouched
t "one number, two files";        pending 2027_02_02_000001_twin_a 2027_02_02_000001_twin_b; run "${SHA:0:8}" 2027_02_02_000001; code 1; says "পুরো নাম বলুন"; untouched
t "the list cannot be read";      echo "SQLSTATE[HY000] [2002] Connection refused" > "$T/pending"; echo 1 > "$T/pending.code"; run "${SHA:0:8}"; code 1; says "জানা যায়নি"; says "Connection refused"; untouched
t "an unknown answer, exit 0";    echo "something else" > "$T/pending"; run "${SHA:0:8}"; code 1; says "জানা যায়নি"; untouched

# ---- 3. the permission and the backup
t "the answer is no";             ANSWER=no; run "${SHA:0:8}"; code 1; says "yes লেখা হয়নি।"; untouched
t "the backup fails";             echo 2 > "$T/dump.code"; run "${SHA:0:8}"; code 1; says "backup নেওয়া যায়নি।"; didnot '^up '; nobackup
t "half a backup";                printf -- '-- MySQL dump\nCREATE TA' > "$T/dump"; run "${SHA:0:8}"; code 1; says "backup নেওয়া যায়নি।"; didnot '^up '; nobackup

# ---- 4. going live
t "no migration";                 run "${SHA:0:8}"; code 0; says "সব যাচাই ঠিক আছে।"; says "migration: এবার কোনোটি ছিল না"; says "লাইভে আছে: ${SHA:0:7}"; quiet 'সতর্কতা|gallery|গ্যালারি|D364'; didnot ATE-THE-ANSWER
  [ "$(find "$H/sms-backups" -name "before-${SHA:0:8}-*.sql" | wc -l)" = 1 ] || no "no backup file"
t "two migrations, by number and by full name"; pending 2027_02_01_000001_add_first 2027_02_01_000002_add_second; run "$SHA" 2027_02_01_000001 2027_02_01_000002_add_second.php; code 0; says "migration চলেছে: 2027_02_01_000002_add_second"
  before "build api" "run --rm"; before "run --rm" mysqldump; before "storage/logs && rm -f .seen" "up -d --no-deps --force-recreate api"; before "chown -R www-data:www-data storage" "migrate --force"; before mysqldump "up -d --no-deps --force-recreate api queue-worker scheduler"; before "up -d --no-deps --force-recreate api" "php-fpm /proc/1/comm"; before "php-fpm /proc/1/comm" "migrate --force"
  before "migrate --force" "db:seed --class=PageGuideSeeder"; before "cache:clear" "frontend-build"; before "wait id-frontend-build" "force-recreate nginx"; did "db:seed --class=CashBookGuideSeeder"; did "storage:link"; did "route:clear"
t "a Windows folder (CRLF, every file executable)"; find "$T/repo" -type f -not -path '*/.git/*' -exec sed -i 's/$/\r/' {} + -exec chmod 777 {} +; run "${SHA:0:8}"; code 0; says "commit-এর বাইরে কোনো বদল নেই।"; find "$T/repo" -type f -not -path '*/.git/*' -exec sed -i 's/\r$//' {} +

t "a file that is not in git";    echo x > "$T/repo/api/new.php"; echo x > "$T/repo/api/.env.production.old"; ANSWER=no; run "${SHA:0:8}"; code 1; says "  api/new.php"; quiet '\.env'; untouched; rm "$T/repo/api/new.php" "$T/repo/api/.env.production.old"

# ---- 5. something goes wrong after that
t "the new api does not start";   echo 1 > "$T/start.code"; run "${SHA:0:8}"; code 1; says "php: why it does not start"; says "নতুন api চালু হয়নি।"; says "backup আছে: $H/sms-backups/before-${SHA:0:8}"; didnot 'migrate --force'
t "the migration fails";          echo 1 > "$T/migrate.code"; run "${SHA:0:8}"; code 1; says "মাঝপথে থেমে গেছে"; says "সব ধাপ শেষ হয়নি"; says "backup আছে: $H/sms-backups/before-${SHA:0:8}"; quiet 'কিছু বদলানো হয়নি'
t "the frontend build fails";     echo 1 > "$T/build.code"; run "${SHA:0:8}"; code 1; says "vite: the build error"; says "frontend build হয়নি (exit 1)"; didnot 'recreate nginx'
t "a page does not open";         printf 502 > "$T/login"; run "${SHA:0:8}"; code 1; says "লগইন পাতা: https://ips.snlms.com/login থেকে 200 আসার কথা, এসেছে 502"; says "1 টি সতর্কতা আছে"
t "data without a login";         printf 200 > "$T/guest"; run "${SHA:0:8}"; code 1; says "থেকে 401 আসার কথা, এসেছে 200"
t "the site shows an old build";  printf index-OLD > "$T/served"; run "${SHA:0:8}"; code 1; says "https://ips.snlms.com/login নতুন build দেখাচ্ছে না"
t "a migration is still waiting"; echo "2027_02_01_000001_add_first ... Pending" > "$T/left"; run "${SHA:0:8}"; code 1; says "এখনো migration বাকি দেখাচ্ছে"
t "a worker keeps restarting";    echo "running 4" > "$T/worker"; run "${SHA:0:8}"; code 1; says "queue-worker ঠিকমতো চলছে না (4 বার বন্ধ হয়ে আবার চালু হয়েছে)"; says "1 টি সতর্কতা আছে"
t "a worker is not running";      echo "exited 0" > "$T/worker"; run "${SHA:0:8}"; code 1; says "queue-worker ঠিকমতো চলছে না (exited)"
t "the site cannot read a worker's file"; echo 1 > "$T/read.code"; run "${SHA:0:8}"; code 1; says "queue-worker-এর লেখা ফাইল সাইট পড়তে পারছে না"; says "2 টি সতর্কতা আছে"
t "errors in the log, without anybody's data"
  cat > "$T/laravel.log" <<'LOG'
[2027-02-01 01:02:03] production.INFO: all is well {"phone":"01700000000"}
[2027-02-01 01:02:04] production.ERROR: SQLSTATE[23000]: 1062 Duplicate entry 'Karim-01711111111' for key 'x' (Connection: mysql, SQL: insert into `students` (`name`) values (Rahim)) {"exception":"[object] (Karim)"}
[2027-02-01 01:02:05] production.CRITICAL: mail to rahim@example.com failed for 8801722222222 {"userId":7}
LOG
  printf '%s\n' '2027/02/01 01:02:03 [error] 1#1: *1 open() "/var/www/frontend/dist/assets/gone.js" failed (2: No such file or directory), client: 203.0.113.9' \
    '2027/02/01 01:02:03 [error] 1#1: *2 limiting requests, excess: 5.1 by zone "login", client: 203.0.113.9' \
    '2027/02/01 01:02:03 [error] 1#1: *3 upstream timed out (110: Connection timed out) while reading, client: 203.0.113.9, server: _' > "$T/nginx.log"
  run "${SHA:0:8}"; code 1; says "3 টি ত্রুটি আছে"; says "Duplicate entry '***' for key 'x'"; says "mail to *** failed for ***"; says "upstream timed out"; [ "$(sed -n '/শেষ ====/,$p' "$T/out" | grep -c "Duplicate entry")" = 1 ] || no "the errors are not in the part to send"; quiet 'karim|rahim|0171|8801|203\.0|gone\.js|limiting'

echo; if [ "$BAD" = 0 ]; then echo "OK: $N tests"; else echo "FAILED: $BAD checks in $N tests"; exit 1; fi
