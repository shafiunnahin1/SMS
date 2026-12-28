$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127
$py = @'
import io, re, sys
def rw(p, f):
    s = io.open(p, encoding='utf-8', newline='').read(); t = f(s)
    assert t != s, p; io.open(p, 'w', encoding='utf-8', newline='').write(t)
step = sys.argv[1]
if step == 'decision':
    row = """| D386 | The weekly holiday in the academic calendar, hours by date, sound and vibration of a push, a morning alarm in the app (HRS.1, HRS.2, SND.1, WAKE.1) (owner, 2026-12-28; amends D383 (2) for the place of the settings and the start time, D85 only for where the weekly holiday is entered; extends D365) | Owner approved (2026-12-28, owner/decision-D386.md). Owner (chat): the weekly holiday is for everybody, students too; in winter the hours are shorter; a phone alarm for teachers, officers, staff, students and guardians 30 minutes before the start of each day; a push makes a sound and vibrates. (1) (Task HRS.1) The weekly holiday is entered on the holidays tab of the academic calendar and only shown, with a link, on the router page; it stays in settings.hr.weekly_holidays and every calculation reads it there. When it is not set nothing takes Friday by itself any more and the calendar says it is not set; tests that expect Friday without the setting follow this, every other assert kept. Taking student attendance on a weekly holiday warns and does not block. (2) (Task HRS.2) One regular set of hours and any number of special ones (name, first and last date, never overlapping), kept in institutions.settings: start and end for teachers, staff and students, and for a class where it differs. The set of the date applies by itself; attendance already entered does not change; late and the reminder of D383 (4) use the start time of that date; the end time is only shown and changes no pay; the class routine does not change. The start times of D383 (2) already saved become the regular hours. (3) (Task SND.1) The app makes a new notification channel with sound, vibration and heads-up display; the server uses it only for a phone whose app version has it, an older app gets a push as before; the phone's own silent and do-not-disturb rules hold. A browser push asks for vibration; its sound is the browser's. (4) (Task WAKE.1) An alarm in the IPS Live app for Android 30 minutes before the start: teachers and staff by their hours, a student by the student's, a guardian by each child's, once per different time; not on a weekly holiday, a holiday or the person's (for a guardian, the child's) approved leave. On for everybody at first; each person can turn it off or change the minutes (users.notification_preferences) and the admin can turn it off for the institution. The app keeps the next 14 days and rings without internet; the server sends a new list without sound when hours, holidays, leave or the choice change and once a week, dates and times only, no name. The app asks for Android's exact alarm permission by a button. No alarm on an iPhone or in a browser. (5) The app's own part (channel, alarm, permission) belongs to the app's session, IPS Live 1.2.0, by a written brief in owner/. No new table, column or package. Order: HRS.1, HRS.2, SND.1, WAKE.1, then WIFI.3. Tasks: HRS.1, HRS.2, SND.1, WAKE.1. |""" + '\n'
    def f(s):
        assert '| D386 |' not in s, 'D386 exists already'
        i = s.index('\n| D385 |') + 1; j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        i = s.index("R21_APPROVED.update({'SOFT.1'"); j = s.index('\n', i) + 1
        return s[:j] + ("# D386: weekly holiday, hours by date, push sound, morning alarm\n"
            "R21_APPROVED.update({'HRS.1': ('D386', ['WIFI.2']), 'HRS.2': ('D386', ['HRS.1']), 'SND.1': ('D386', ['HRS.2']), 'WAKE.1': ('D386', ['SND.1'])})\n"
            "R21_CONTROLLERS.update({'HRS.1': {'WeeklyHolidayController': 'D386'}, 'HRS.2': {'InstitutionHoursController': 'D386'}, 'WAKE.1': {'AlarmController': 'D386'}})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d386.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D386 weekly holiday, hours by date, push sound, morning alarm (HRS.1, HRS.2, SND.1, WAKE.1)" -m "Change-Request: D386"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D386 HRS.1, HRS.2, SND.1, WAKE.1" -m "Change-Request: D386"
git push origin claude/r216-omr-d127
git log --oneline -3
