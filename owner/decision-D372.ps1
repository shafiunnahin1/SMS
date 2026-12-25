$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127
$py = @'
import io, sys
def rw(p, f):
    s = io.open(p, encoding='utf-8', newline='').read(); t = f(s)
    assert t != s, p; io.open(p, 'w', encoding='utf-8', newline='').write(t)
def after(s, start, new):
    assert '| D372 |' not in s and "('D372'" not in s, 'D372 is already used'
    i = s.index(start); j = s.index('\n', i) + 1
    nl = '\r\n' if s[j-2:j] == '\r\n' else '\n'
    return s[:j] + new + nl + s[j:]
step = sys.argv[1]
if step == 'decision':
    row = '| D372 | Push is on by default for every kind of message; whoever does not want it turns it off (PUSH.4) (owner, 2026-12-26; amends D365 (7)) | Owner approved (2026-12-26). (Task PUSH.4) (1) The main push switch of an institution (`institutions.settings.push.enabled`) is on when nothing was chosen, for present and new institutions. This replaces the first half of D365 (7), "Push is off per institution by default and is switched on for IPS first". (2) Every event that can be pushed is on by default, those of PUSH.3 and later ones too, and so is each person\'s own choice (`users.notification_preferences.push`). (3) Each person turns push off for all their own phones with the own switch of PUSH.2; the bell message still comes. (4) The admin\'s switches stay: an institution that turned push, or one event, off keeps it off. (5) What does not change: nothing is sent without the Firebase key on the server, a registered phone and the phone\'s own permission; SMS goes as before and "push instead of SMS" stays off; the short texts without amount, mark, salary, health or reason; no quiet hours; the privacy page and the Play Data safety form come before the app version with push (D365 (10)). No new table, column, migration or package. docs/modules/notifications.md is updated. |'
    rw('docs/LOCKED-DECISIONS.md', lambda s: after(s, '| D371 |', row))
else:
    new = "R21_APPROVED.update({'PUSH.4': ('D372', ['PUSH.2'])})   # D372: push on by default, whoever does not want it turns it off"
    rw('infra/guard/agent_guard.py', lambda s: after(s, "R21_APPROVED.update({'WEBD.9': ('D371'", new))
'@
$f = Join-Path $env:TEMP "d372.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D372 push is on by default, whoever does not want it turns it off (PUSH.4)" -m "Change-Request: D372"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D372 PUSH.4" -m "Change-Request: D372"
git push origin claude/r216-omr-d127
git log --oneline -3
