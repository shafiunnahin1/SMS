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
    row = '| D339 | Every popup of the app uses SweetAlert2 (owner, 2026-12-15; task SWA.1; amends the ConfirmModal and Toaster of docs/design/component-library.md) | Owner approved (2026-12-15, owner/decision-D339.md). (Task SWA.1, after EXF.1) (1) One new package, sweetalert2, pinned with its lockfile; no other package. (2) openConfirm runs on SweetAlert2 so every page changes at once without page code changes; Cancel is focused first, Esc and the backdrop close, a dangerous action has a red button and a warning icon. (3) addToast also uses the SweetAlert2 toast. (4) Colours come from theme tokens (no hex, lint:theme green), dark theme works, button text from t() in Bangla, English and Arabic, Arabic right to left. (5) Form dialogs (Modal) stay as they are. No test is weakened or removed; new tests: confirm runs the action, cancel and Esc do not, the toast shows, Bangla and English, 360px and desktop. Task: SWA.1. |' + '\n'
    def f(s):
        assert '| D339 |' not in s, 'D339 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-9]|3[0-8]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'CONT.1'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D339: SWA.1 SweetAlert2 popups\n"
            "R21_APPROVED.update({'SWA.1': ('D339', ['EXF.1'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d336.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D339 SweetAlert2 popups" -m "Change-Request: D339"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D339 SWA.1" -m "Change-Request: D339"
git push origin claude/r216-omr-d127
git log --oneline -3
