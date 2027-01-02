#!/usr/bin/env bash
# PDF সমস্যা খোঁজার স্ক্রিপ্ট - শুধু পড়ে, কিছু বদলায় না। WSL-এ প্রজেক্ট ফোল্ডার থেকে চালান:
#   cd "/mnt/e/Projects/School Management"; tr -d "\r" < owner/check-pdf.sh > ~/check-pdf.sh; bash ~/check-pdf.sh
set -uo pipefail
DC=(docker compose -p sms-local-staging -f docker-compose.prod.yml -f docker-compose.staging.yml)
echo "==== ১. api container চলছে কি না"
"${DC[@]}" ps api
echo "==== ২. chromium আছে কি না"
"${DC[@]}" exec -T api sh -c 'ls -l /usr/bin/chromium; /usr/bin/chromium --version' 2>&1 | head -5
echo "==== ৩. chromium নিজে একটি খালি PDF বানাতে পারে কি না"
"${DC[@]}" exec -T api sh -c 'cd /tmp && timeout 60 /usr/bin/chromium --headless --no-sandbox --disable-gpu --print-to-pdf=/tmp/t.pdf about:blank >/dev/null 2>&1; ls -l /tmp/t.pdf 2>&1; rm -f /tmp/t.pdf' 2>&1 | tail -3
echo "==== ৪. /tmp ও ডিস্কের জায়গা"
"${DC[@]}" exec -T api sh -c 'df -h /tmp / | tail -2; ls -ld /tmp'
echo "==== ৫. লগে PDF-এর শেষ ত্রুটির ধরন (শুধু ত্রুটির শিরোনাম, নাম বা ফোন নয়)"
"${DC[@]}" exec -T api sh -c 'ls -t storage/logs/*.log 2>/dev/null | head -1 | xargs -r grep -aoE "(HeadlessChromium[A-Za-z\\\\]*Exception|[A-Za-z\\\\]*Exception): [^{\"]{0,160}" | grep -aiE "chrom|pdf|browser|timeout|socket|process" | tail -5'
echo "==== শেষ। পুরো লেখাটা কপি করে পাঠান।"
