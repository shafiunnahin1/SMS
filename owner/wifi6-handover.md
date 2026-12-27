# WIFI.6 হস্তান্তর নোট (অন্য অ্যাকাউন্ট বা সেশনের জন্য)

শাখা `claude/wifi6-attendance-requests` (base `claude/r216-omr-d127`)। PR এখনো খোলা হয়নি। নির্দেশ: `owner/router-attendance-session-brief.md`, D383 (11)-(13)।

## লেখা শেষ
- Server: migration `2027_02_04_000001`, `StaffAttendanceRequest`, `AttendanceRequestService`, `StaffAttendanceRequestController`, দুই হাজিরা controller-এ `cancel`, `PresenceAnnouncer::requested/requestDecided`, `AttendanceSummary::unmarked`, সব নিবন্ধন, নথি, `AttendanceRequestTest`।
- পর্দা: `/teacher|staff|accountant/my-attendance` (`MyAttendance.jsx`), `/admin/hr/attendance`-এ অনুরোধ, "হাজিরা বাতিল", বাদ পড়া নাম; বেতনের খসড়ায় হাজিরা না দেওয়া দিন; গাইড, মেনু, বার্তা, test।

## বাকি (এই ক্রমে)
1. পুরো PHP suite, `npm run build`, গাইডের PHP test (`tests/Feature/Guides`); ভুল পেলে কোড ঠিক করা।
2. `docs/PROGRESS.md`-এ WIFI.6 `[x]` করা (যা চলেছে তার ফলসহ), guard, push।
3. নতুন PR খোলা (নিজে merge নয়), CI দেখা; মালিককে বাংলায় জানানো ও লাইভের কমান্ড: `bash ~/deploy-live.sh <commit> 2027_02_04_000001`।
4. এরপর WIFI.2 -> WIFI.3 -> WIFI.4 -> WIFI.5, তারপর QBSRC.1, QBSRC.2 (D382 + D384)।

## জানা দরকার
- WIFI.1 লাইভে (`ff182056`); চার প্রতিষ্ঠানেই রাউটারের হাজিরা বন্ধ। মালিকের দিকে বাকি: লগইন করে হাতে হাজিরা বদল ও আসল push দেখা। মালিকের PC-তে C-তে 6.8 GB, E-তে 5.6 GB খালি: বড় ফাইল বা নতুন worktree নয়।
- Base-এ একটি frontend test (`WebsiteSettings.test.jsx`, "takes the place for the map") CI-তে একবার ব্যর্থ হয়েছে; একই কোডে PR 129-এ ও এখানে পাস। কারণ খোঁজা হয়নি।
- `verify.py . --deep`-এর দুটি পুরোনো finding base-এও আছে (`AGENT-PLAN-R1.md` stale, `fee_structures` UNIQUE)।
- মালিকের কাছে খোলা প্রশ্ন: ছবির মতো নতুন থিমের সিদ্ধান্তের খসড়া (D385) ও নমুনা ছবি বানানো হবে কি না। হ্যাঁ না পেলে শুরু নয়।
