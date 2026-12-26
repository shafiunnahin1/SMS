$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127; if ($LASTEXITCODE) { throw "git pull failed: nothing was changed, run the script again" }
$py = @'
import io, sys
def rw(p, f):
    s = io.open(p, encoding='utf-8', newline='').read(); t = f(s)
    assert t != s, p; io.open(p, 'w', encoding='utf-8', newline='').write(t)
def after(s, start, new):
    assert '| D377 |' not in s and "('D377'" not in s, 'D377 is already used'
    i = s.index(start); j = s.index('\n', i) + 1
    nl = '\r\n' if s[j-2:j] == '\r\n' else '\n'
    return s[:j] + new.replace(chr(10), nl) + nl + s[j:]
if sys.argv[1] == 'decision':
    row = """| D377 | Reminders of unpaid fees: by hand or automatic, to everybody with dues or to chosen students, bell and push first, SMS only to who has not seen it (DUE.1, DUE.2) (owner, 2026-12-26; extends D208, D211 and D374) | Owner approved (2026-12-26). (1) (Task DUE.1) Page `/admin/fees/reminders` (menu Fees): the students with unpaid fees of any kind (tuition, exam, transport, hostel and the rest), each with the amount and the date of the last reminder; filters by class, section and smallest amount; tick everybody or only some. (2) Bell and push go first (free). SMS goes later, only for the students whose parents have not seen it: "seen" = one of the student's parent accounts opened the message from the bell or the push, or marked it read (`read_at` of the bell row); only showing on the phone's screen is not seen. A student without a parent account has nobody who could see it, so the guardian's phone gets the SMS. When one phone is for several children, it is one message, and one parent who saw it is enough. By hand: the person chooses bell and push only; bell and push, then SMS after 1, 2 or 3 days to who has not seen it; or SMS at once to all. The report of a run shows who has seen it and has a button to send the SMS to the rest now. Before any SMS sent by hand the page shows recipients, parts, the highest possible cost in taka and the wallet balance; 500 or more recipients need the typed number. An SMS that waits can be cancelled. (3) (Task DUE.2) Automatic: one or two days of the month and an hour between 07:00 and 21:00; for everybody with dues or only for the students ticked for it; a student can also be left out. Bell and push go on that day; the SMS has its own switch, because only SMS costs money, and goes 1, 2 or 3 days later (1 unless changed) at the same hour to who has not seen it. All automatic reminders are OFF until the admin switches them on, and the page shows what the next one would cost today. (4) The amount is worked out again just before the bell and again just before the SMS; who has paid gets nothing. The same phone gets one SMS with all the children's names and their dues together. The text is an SMS template that can be reworded (D374 (4)); push never shows the name or the amount, the bell does. (5) Nothing goes by SMS at night (22:00-07:00) or to a guardian who refused SMS; the automatic SMS skips a guardian who had a due reminder SMS in the last 3 days. (6) If the wallet cannot pay for all of an automatic run, no SMS of that run goes, and the admin is told in the bell; the own API needs no wallet (D59). (7) Every run, by hand or automatic, is a row in `sms_campaigns` with kind `reminder` and has a report of sent and failed; it is in the audit log without names, phones or amounts. (8) For the admin and whoever the admin ticks for the page (D359), the accountant included; the automatic settings are changed by the admin only. (9) The two installment reminders of D211 stay as they are, with the D208 mode of `fee_due_reminder`; D208 does not govern this page. (10) Data: one new table `fee_reminder_students` (institution_id, student_id, choice `include` or `exclude`, created_by, created_at; one row per student) by a new migration; the settings live in `institutions.settings.fee_reminder`. No other table, column or package. (11) Routes under `/fees/reminders` (controller FeeReminderController); they replace the three planned `/fees/reminder/*` lines of docs/API.md. Order: DUE.1, then DUE.2, each in its own PR. docs/API.md, docs/API-ERRORS.md, docs/modules/communication-plus.md, docs/modules/notifications.md, docs/database/schema.sql and the generated scope and export files are updated with the tasks. |"""
    rw('docs/LOCKED-DECISIONS.md', lambda s: after(s, '| D376 |', row))
else:
    new = chr(10).join(["""R21_APPROVED.update({'DUE.1': ('D377', ['CPL.3']), 'DUE.2': ('D377', ['DUE.1'])})   # D377: reminders of unpaid fees""", """R21_TABLES.update({'DUE.1': {'fee_reminder_students': 'D377'}, 'DUE.2': {'fee_reminder_students': 'D377'}})""", """R21_CONTROLLERS.update({'DUE.1': {'FeeReminderController': 'D377'}, 'DUE.2': {'FeeReminderController': 'D377'}})"""])
    rw('infra/guard/agent_guard.py', lambda s: after(s, "R21_CONTROLLERS.update({'MSG.1': {'MessageController': 'D374'}", new))
'@
$f = Join-Path $env:TEMP "d377.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md; if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "decision: D377 reminders of unpaid fees (DUE.1, DUE.2)" -m "Change-Request: D377"; if ($LASTEXITCODE) { throw "git commit failed" }
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py; if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "guard: D377 DUE.1, DUE.2" -m "Change-Request: D377"; if ($LASTEXITCODE) { throw "git commit failed" }
git push origin claude/r216-omr-d127; if ($LASTEXITCODE) { throw "git push failed: the commits are only on this computer, run: git push origin claude/r216-omr-d127" }
git log --oneline -3
