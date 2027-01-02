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
    row = """| D402 | The fee switches of the SSC and of the HSC examinees are apart (BRD.5) (owner, 2027-01-03; amends D397 (1)) | Owner approved (owner/decision-D402.md; approved by running owner/decision-D402.ps1). School and college only. Form fill-up, exams and everything else of the SSC and the HSC examinees are at different times. BRD.5, after BRD.3: (1) each switch of D397 (1) for a yearly, transport, hostel, mess or other regular fee after the academic year becomes two, one for the SSC and one for the HSC examinees, side by side on the same card. (2) The switch for the unpaid first-stage dues becomes two: class 9 for the SSC and class 11 for the HSC examinees, each turned on only after the admin saw the names and the total of that exam. (3) A group without examinees is not shown, unless one of its switches is still on. (4) What is on or off now stays so for both groups, from the same date, so no due changes by itself. (5) Only the admin changes a switch; the audit says which exam. All else of D397 (1) stays: no tuition after the year, a monthly fee counts from the month it was turned on until it is turned off, the unpaid months between stay listed, transport, hostel and mess fees only from who uses them, a fee set for the examinees' own section may still be taken; no payment or receipt changes (D32). Kept in the institution's settings; no new table, column or package. A test of these switches changes only in naming the exam; every other assert is kept. |""" + '\n'
    def f(s):
        assert '| D402 |' not in s, 'D402 exists already'
        i = s.index('\n| D401 |') + 1; j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        assert "'BRD.5'" not in s, 'BRD.5 exists already'
        i = s.index("R21_APPROVED.update({'NAM.1'"); j = s.index('\n', i) + 1
        return s[:j] + ("# D402: the fee switches of the SSC and of the HSC examinees are apart\n"
            "R21_APPROVED.update({'BRD.5': ('D402', ['BRD.3'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d402.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "decision: D402 fee switches of SSC and HSC examinees apart (BRD.5)" -m "Change-Request: D402"
if ($LASTEXITCODE) { throw "git commit failed" }
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "guard: D402 BRD.5" -m "Change-Request: D402"
if ($LASTEXITCODE) { throw "git commit failed" }
git push origin claude/r216-omr-d127
if ($LASTEXITCODE) { throw "git push failed" }
git log --oneline -3
