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
    row = '| D352 | Receipt opens in a pop-up on the receipts page (RCP.1) (owner, 2026-12-19; amends D325 (5)) | Owner approved (2026-12-19). (1) On the receipts page (`/admin/fees/receipts` and the accountant copy) the eye icon opens the receipt in a pop-up (modal), not below the list. (2) The pop-up has the same ReceiptView as today: office-copy and colour choice, print, PDF, JPG download and share; cancel / correct (D325 (6)) stay inside the pop-up for those who may. (3) The PDF button downloads the file; when the server cannot make it, a clear error message is shown (never a silent nothing). (4) Close button and Esc close the pop-up; it works at 360px width. (5) No new package, table, column or route. Task: RCP.1. |' + '\n'
    def f(s):
        assert '| D352 |' not in s, 'D352 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3[0-9][0-9] \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_TABLES.update({'GDE.2'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D352: receipt pop-up on the receipts page (RCP.1)\n"
            "R21_APPROVED.update({'RCP.1': ('D352', ['GDE.7'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d352.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D352 receipt pop-up on the receipts page (RCP.1)" -m "Change-Request: D352"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D352 RCP.1" -m "Change-Request: D352"
git push origin claude/r216-omr-d127
git log --oneline -3
