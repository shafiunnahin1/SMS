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
    row = '| D333 | The direct admission stays confirmed while its fee is unpaid (owner, 2026-12-15; completes D332) | Owner approved (2026-12-15). (Task NYA.4) D332 says the new admission form admits a student confirmed straight away, paid or not. Today a place is confirmed only once its admission fee is paid (D317), and the nightly check turns an unpaid place back to waiting; the year switch moves only confirmed places. So a place made by the new form is marked as a direct admission: a new column year_students.admitted_direct (TINYINT(1) NOT NULL DEFAULT 0; schema.sql to match), set to 1 only by the new form. A direct place is kept confirmed whether its admission fee is paid or not; its unpaid fees stay as dues. Every other place works as before. The migration for students.referred_by (D332) and this one are allowed for Task NYA.4 (tables students and year_students). Tests: a direct place stays confirmed unpaid, also after the list and nightly re-check; an ordinary unpaid place still waits; the year switch moves the direct place. Task: NYA.4. |' + '\n'
    def f(s):
        assert '| D333 |' not in s, 'D333 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-9]|3[0-2]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'CONT.1'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D333: NYA.4 may add students.referred_by and year_students.admitted_direct\n"
            "R21_TABLES.update({'NYA.4': {'students': 'D333', 'year_students': 'D333'}})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d333.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D333 direct admission stays confirmed" -m "Change-Request: D333"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D333 NYA.4 tables" -m "Change-Request: D333"
git push origin claude/r216-omr-d127
git log --oneline -3
