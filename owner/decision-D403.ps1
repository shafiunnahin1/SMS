$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127
if ($LASTEXITCODE) { throw "git pull failed" }
$py = @'
import io, re, sys
def rw(p, f):
    s = io.open(p, encoding='utf-8', newline='').read(); t = f(s)
    assert t != s, p; io.open(p, 'w', encoding='utf-8', newline='').write(t)
step = sys.argv[1]
if step == 'decision':
    row = """| D403 | Monthly attendance sheet on paper, the month report of a whole class and new attendance pages (ATS.1-ATS.3) (owner, 2027-01-03; extends D401, D386) | Owner approved (owner/decision-D403.md; approved by running owner/decision-D403.ps1). Some institutions allow no phone and have no computer in the classroom: the attendance is taken on paper and entered in the office. Every institution type; a coaching centre or private batch shows its batch name. (1) ATS.1, after BRD.5: an A4 landscape PDF for a section and a month (the last, this and the next one): institution, class - group - section - session, month, class teacher, number of students; a row for each student with roll and name, a column for each school day with its weekday, printed by choice either empty for the whole month or with the marks of the days whose attendance is already saved and every other day empty; the totals always empty; the English letters P present, A absent, Lt late and Lv leave in every language, with their meaning above the table; the weekly holidays and the other holidays of the academic calendar get no column, so that the cells are larger, and are named in a line above the table; five empty rows, lines for signatures, the heading again on each page; a whole class gives every section, each on a new page. (2) ATS.2, after ATS.1: the month report of a section or a whole class in the same grid with every day of the month, the holidays grey, each day filled, and the totals and the rate of each student, on the screen, in print and as PDF; a day without attendance stays empty and is not an absence; the rate is worked out as before. (3) ATS.3, after ATS.2: the page of a day shows the counts, large coloured buttons and a search by name or roll; the rolls of the absent may be typed, everyone else is present, the names are shown before saving; a month grid like the paper sheet takes several days at once, an empty cell stays empty, no coming day and no holiday can be written; saving from the month grid sends the absence SMS and bell only for today. Who may take and see attendance stays as it is; the sheet is printed by whoever may take the attendance of that section. No saved attendance changes; no new table, column or package. A test that assumed the former look of these pages changes only in that part; every other assert is kept. |""" + '\n'
    def f(s):
        assert '| D403 |' not in s, 'D403 exists already'
        i = s.index('\n| D402 |') + 1; j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        assert "'ATS.1'" not in s, 'ATS exists already'
        i = s.index("R21_APPROVED.update({'BRD.5'"); j = s.index('\n', i) + 1
        return s[:j] + ("# D403: monthly attendance sheet, month report of a whole class, attendance pages\n"
            "R21_APPROVED.update({'ATS.1': ('D403', ['BRD.5']), 'ATS.2': ('D403', ['ATS.1']), 'ATS.3': ('D403', ['ATS.2'])})\n"
            "R21_CONTROLLERS.update({t: {'AttendanceSheetController': 'D403'} for t in ('ATS.1', 'ATS.2', 'ATS.3')})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d403.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "decision: D403 monthly attendance sheet and pages (ATS.1-ATS.3)" -m "Change-Request: D403"
if ($LASTEXITCODE) { throw "git commit failed" }
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "guard: D403 ATS.1-ATS.3" -m "Change-Request: D403"
if ($LASTEXITCODE) { throw "git commit failed" }
git push origin claude/r216-omr-d127
if ($LASTEXITCODE) { throw "git push failed" }
git log --oneline -3
