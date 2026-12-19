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
    row = '| D336 | A new admission form starts with marital status unmarried and the institution union too (owner, 2026-12-15; extends the 2026-12-13 SF.2 location rule) | Owner approved (2026-12-15). (Task LOC.1, after FAF.2) Every admission form starts a new admission with marital status unmarried, which can be changed. Like the upazila and district (owner 2026-12-13, SF.2), the general settings get a union box (settings location.union); a new admission present address starts with it and it can be typed over. An edit of an existing student is never prefilled. No new table or column. The StudentOneFormTest check that a union in the general settings is refused becomes: a union is kept, and an unknown key is still refused. Tests: the union is stored, returned and reaches the signed-in user; an unknown key is refused; a new admission form starts with the union and unmarried; an edit does not. Task: LOC.1. |' + '\n'
    def f(s):
        assert '| D336 |' not in s, 'D336 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-9]|3[0-5]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'CONT.1'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D336: LOC.1 union and unmarried on the admission form\n"
            "R21_APPROVED.update({'LOC.1': ('D336', ['FAF.2'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d336.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D336 union and unmarried on the admission form" -m "Change-Request: D336"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D336 LOC.1" -m "Change-Request: D336"
git push origin claude/r216-omr-d127
git log --oneline -3
