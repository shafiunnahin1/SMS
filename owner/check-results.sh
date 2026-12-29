#!/usr/bin/env bash
# একজন শিক্ষার্থীর ফলাফল কেন দেখাচ্ছে না, তার পরীক্ষা। শুধু পড়ে, কিছু বদলায় না; কোনো নাম দেখায় না।
# প্রজেক্ট ফোল্ডার থেকে (WSL): tr -d '\r' < owner/check-results.sh > ~/check-results.sh && bash ~/check-results.sh <শিক্ষার্থীর আইডি>
set -euo pipefail
id="${1:-}"
[[ "$id" =~ ^[0-9A-Za-z-]{3,20}$ ]] || { echo 'শিক্ষার্থীর আইডি দিন: bash ~/check-results.sh <আইডি>'; exit 1; }
[ -f docker-compose.staging.yml ] || { echo 'আগে লিখুন: cd "/mnt/e/Projects/School Management"'; exit 1; }
docker compose -p sms-local-staging -f docker-compose.prod.yml -f docker-compose.staging.yml exec -T mysql \
  sh -c 'exec mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE" 2>/dev/null' <<SQL
SET SESSION TRANSACTION READ ONLY;
SELECT s.id AS sid, s.student_id AS code, s.status, s.religion, r.exam_id, ANY_VALUE(e.name) AS exam, ANY_VALUE(e.status) AS exam_status,
       COUNT(r.id) AS subjects, SUM(r.is_absent=1) AS absent, SUM(r.marks_obtained IS NOT NULL) AS with_marks, MAX(r.updated_at) AS changed
FROM students me
JOIN users mu ON mu.id=me.user_id
JOIN users u ON u.name=mu.name AND u.institution_id=mu.institution_id
JOIN students s ON s.user_id=u.id
LEFT JOIN results r ON r.student_id=s.id
LEFT JOIN exams e ON e.id=r.exam_id
WHERE me.student_id='$id'
GROUP BY s.id, r.exam_id
ORDER BY s.id, r.exam_id;
SQL
