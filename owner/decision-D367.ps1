$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127
$py = @'
import io, sys
def rw(p, f):
    s = io.open(p, encoding='utf-8', newline='').read(); t = f(s)
    assert t != s, p; io.open(p, 'w', encoding='utf-8', newline='').write(t)
def after(s, start, new):
    assert '| D367 |' not in s and "('D367'" not in s, 'D367 is already used'
    i = s.index(start); j = s.index('\n', i) + 1
    nl = '\r\n' if s[j-2:j] == '\r\n' else '\n'
    return s[:j] + new + nl + s[j:]
step = sys.argv[1]
if step == 'decision':
    row = '| D367 | The parent portal no longer asks for photo consent (CONS.2) (owner, 2026-12-24; extends D364 (D)) | Owner approved (2026-12-24). (Task CONS.2) The "privacy and consent" screen a parent sees at the first portal login drops the optional photo choice; the same line of information as on the paper form (D364) is shown instead, and the draft / lawyer note under the screen is removed, as on the paper form. The screen no longer sends a photo choice to the server. The data consent (required) and the SMS consent stay as they are, and how to withdraw them. No row of `consents` is changed or deleted, no migration, and the server still accepts the type photo for the old records. docs/legal/privacy-and-consent.md section 3 is aligned. Tests: the screen shows two choices and the information line, and saving sends only data_processing and sms. |'
    rw('docs/LOCKED-DECISIONS.md', lambda s: after(s, '| D366 |', row))
else:
    new = "R21_APPROVED.update({'CONS.2': ('D367', ['CONS.1'])})   # D367: no photo consent in the parent portal"
    rw('infra/guard/agent_guard.py', lambda s: after(s, "R21_APPROVED.update({'WEBD.7': ('D364'", new))
'@
$f = Join-Path $env:TEMP "d367.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D367 the parent portal no longer asks for photo consent (CONS.2)" -m "Change-Request: D367"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D367 CONS.2" -m "Change-Request: D367"
git push origin claude/r216-omr-d127
git log --oneline -3
