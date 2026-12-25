#!/usr/bin/env bash
# লাইভ সাইটে (WSL-এর sms-local-staging) PDF কেন হচ্ছে না তা দেখার স্ক্রিপ্ট। শুধু দেখে; সাইট, ডেটাবেস বা সেটিংয়ের কিছু বদলায় না।
# প্রজেক্ট ফোল্ডার থেকে, ফাইল থেকে চালাতে হবে (pipe করে নয়):  bash ~/check-pdf-2.sh
# শিক্ষার্থীর কোনো তথ্য নেয় না: পরীক্ষার PDF নমুনা নাম দিয়ে তৈরি হয়। password, .env, ফোন বা ইমেইল দেখায় না।
set -uo pipefail
cd "$(git --no-optional-locks -c safe.directory='*' rev-parse --show-toplevel 2>/dev/null || pwd)"
[ -f docker-compose.staging.yml ] || { echo 'এটি প্রজেক্ট ফোল্ডার নয়। আগে লিখুন: cd "/mnt/e/Projects/School Management"'; exit 1; }
dcin() { docker compose -p sms-local-staging -f docker-compose.prod.yml -f docker-compose.staging.yml "$@"; }
dc() { dcin "$@" </dev/null; }
clean() {
  sed -E -e 's/ \((Connection|SQL): .*//' -e "s/(entry|value:?) '[^']*'/\1 '***'/g" -e 's/, (client|server|request): .*//' -e 's/\?[^ "]*//g' \
    -e 's/[[:alnum:]._%+-]+@[[:alnum:].-]+/***/g' -e 's/[0-9]{9,}/***/g' | cut -c1-900
}

echo "==== ১. server-এর অবস্থা ===="
dc exec -T api sh -c 'chromium --version 2>&1 | tail -1; php -v | head -1; echo "sandbox off: $PDF_CHROME_NO_SANDBOX, binary: $PDF_CHROME_BINARY"
  df -h /tmp /dev/shm /var/www/api/storage/app | cut -c1-110; grep -E "MemTotal|MemAvailable|SwapFree" /proc/meminfo; ls -ld /tmp /var/www /tmp/sms-chrome-home 2>&1; ls /tmp | wc -l; ps ax 2>/dev/null | grep -c "[c]hromium"' 2>&1 | clean

echo; echo "==== ২. ওয়েব server-এর ব্যবহারকারী হয়ে একটি নমুনা PDF ===="
dcin exec -T -u www-data -e HOME=/var/www api php 2>&1 <<'PHP' | clean
<?php
chdir('/var/www/api'); require 'vendor/autoload.php'; $app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); app()->setLocale('bn');
echo 'config: binary=', json_encode(config('pdf.chrome_binary')), ' no_sandbox=', json_encode(config('pdf.no_sandbox')), ' timeout_ms=', config('pdf.timeout_ms'), "\n";
$rows = array_map(fn ($i) => ['roll_no' => $i, 'student' => ['name' => "নমুনা $i", 'student_id' => "S-$i"], 'group' => ['name' => 'বিজ্ঞান'], 'batch' => ['name' => 'ক']], range(1, 60));
foreach ([1, 2] as $n) {
    $t = microtime(true);
    try {
        $b = app(App\Services\PdfService::class)->render('pdf.roll-list', ['year' => (object) ['name' => '2027'], 'program' => (object) ['name' => 'Class 10'], 'rows' => $rows]);
        echo "PDF $n: ", str_starts_with($b, '%PDF') ? 'হয়েছে' : 'হয়নি', ', ', strlen($b), ' byte, ';
    } catch (Throwable $e) {
        echo "PDF $n: হয়নি\n", get_class($e), ': ', mb_substr($e->getMessage(), 0, 700), "\n  @ ", basename($e->getFile()), ':', $e->getLine(), "\n  ";
    }
    echo round(microtime(true) - $t, 1), " সেকেন্ড\n";
}
PHP

echo; echo "==== ৩. Chromium সরাসরি (৮ সেকেন্ড) ===="
dc exec -T -u www-data api sh -c 'd=$(mktemp -d); HOME=$d timeout 8 chromium --headless=new --no-sandbox --disable-dev-shm-usage --disable-gpu --remote-debugging-port=0 --user-data-dir=$d/u about:blank 2>&1 | grep -v dbus | head -15; rm -rf "$d"' 2>&1 | clean

echo; echo "==== ৪ক. PDF-এর শেষ ভুলের পুরো লেখা (১৯ ডিসেম্বর শুধু প্রথম লাইন দেখা হয়েছিল) ===="
dc exec -T api sh -c 'cat $(ls -tr storage/logs/*.log)' 2>/dev/null | grep -aE -A6 '\.ERROR: .*(Chrome|Devtools|HeadlessChromium|Wrench|pdf)' | grep -avE '^#|stacktrace' | tail -14 | clean

echo; echo "==== ৪. লগে সর্বশেষ ত্রুটি ===="
{ dc exec -T api sh -c 'cat storage/logs/*.log' 2>/dev/null; dc logs --no-log-prefix api 2>&1; } | grep -aE '[A-Za-z]\.(ERROR|CRITICAL|ALERT|EMERGENCY): |PHP (Fatal|Parse) error|server reached|exited on signal' | sort -u | tail -12 | clean
dc exec -T nginx cat /var/log/nginx/schoolapp_error.log 2>/dev/null | grep -aE 'upstream|FastCGI' | tail -5 | clean
echo; echo "শেষ। কিছু বদলানো হয়নি। উপরের পুরো লেখাটি আমাকে পাঠান।"
