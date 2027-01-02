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
    row = """| D401 | Schools and colleges name a section "class - group - section - session"; no batch name to type (NAM.1-NAM.2) (owner, 2027-01-02; amends D296 (4)) | Owner approved (owner/decision-D401.md; approved by running owner/decision-D401.ps1). School and college only; coaching centres and private batches keep their batch name. What is missing is left out. (1) Session = the academic year of the section (2027); in a class with a board stage (9 to 12) the board session worked out from that academic year: 9 and 11 in 2027 = 2027-28, 10 and 12 in 2027 = 2026-27. On the own page of a student the own board session of the enrollment (D349) is shown, which may differ for an irregular student. A section without an academic year shows no session. (2) NAM.1, after YR.3: the rule lives in one place and every screen takes the name from there; the name field is called section and may be empty, but one academic year, class and group has at most one section without a name; the list without sections shows only class and session instead of "whole class"; a list with its own class column does not repeat the class; the examinee mark of D397 stays. (3) NAM.2, after NAM.1: the same name on reports, tabulation sheets, admit cards, ID cards, receipts, routines, Excel files, bell and push messages; an SMS gets class and section without the session, so that it does not grow. Display only: no roll, enrollment, due, attendance, mark or payment row and no stored section name changes (D32); no new table, column or package. A test that assumed the former name changes only in that name; every other assert is kept. |""" + '\n'
    def f(s):
        assert '| D401 |' not in s, 'D401 exists already'
        i = s.index('\n| D400 |') + 1; j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        assert "'NAM.1'" not in s, 'NAM exists already'
        i = s.index("R21_CONTROLLERS.update({'PRL.1'"); j = s.index('\n', i) + 1
        return s[:j] + ("# D401: schools and colleges name a section class - group - section - session\n"
            "R21_APPROVED.update({'NAM.1': ('D401', ['YR.3']), 'NAM.2': ('D401', ['NAM.1'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d401.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "decision: D401 section names of schools and colleges (NAM.1-NAM.2)" -m "Change-Request: D401"
if ($LASTEXITCODE) { throw "git commit failed" }
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "guard: D401 NAM.1-NAM.2" -m "Change-Request: D401"
if ($LASTEXITCODE) { throw "git commit failed" }
git push origin claude/r216-omr-d127
if ($LASTEXITCODE) { throw "git push failed" }
git log --oneline -3
