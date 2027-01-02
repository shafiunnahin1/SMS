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
    row = """| D396 | New buttons on the SN-LMS landing page (LBTN.1) (owner, 2027-01-02; extends D251, D258 and D259) | Owner approved (owner/decision-D396.md; approved by running owner/decision-D396.ps1; sample owner/landing-buttons-sample.html). (Task LBTN.1, after UPL.4, independent of the BUS tasks) (1) Only the landing page of the central host and the submit button of its institution signup form; no institution site, panel or Super Admin page changes, and it is not a theme. The 3D campus still opens first and its scene does not change; the buttons over it get the new look. Texts, modules, prices, video, brochure and footer links stay. (2) Look, in the blue and gold of the logo: buttons with a light top edge and a dark lower lip that go down when pressed; a light turning round the edge of the main button and the registration button; a pull towards the pointer with a mouse only; a light sweep that stops after a few times; a sliding chosen tab for the institution type, also by arrow keys; frosted glass for the header, the second button and a floating bottom bar with login and registration, which leaves at the registration part. (3) The signup button shows busy, then done; done only after the server accepted it, and an error shows as today. While registration is closed no registration button shows anywhere. (4) With reduced motion nothing moves; targets are at least 44px high, text contrast at least 4.5 to 1, the keyboard focus is visible; only transform and opacity are animated; Bangla and English both fit. (5) No cart or quantity control, no new package, table, migration or API; existing tests are kept as they are. |""" + '\n'
    def f(s):
        assert '| D396 |' not in s, 'D396 exists already'
        i = s.index('\n| D395 |') + 1; j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        assert "'LBTN.1'" not in s, 'LBTN exists already'
        i = s.index("R21_CONTROLLERS.update({t: {'BusController'"); j = s.index('\n', i) + 1
        return s[:j] + ("# D396: new buttons on the SN-LMS landing page\n"
            "R21_APPROVED.update({'LBTN.1': ('D396', ['UPL.4'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d396.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "decision: D396 new buttons on the SN-LMS landing page (LBTN.1)" -m "Change-Request: D396"
if ($LASTEXITCODE) { throw "git commit failed" }
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "guard: D396 LBTN.1" -m "Change-Request: D396"
if ($LASTEXITCODE) { throw "git commit failed" }
git push origin claude/r216-omr-d127
if ($LASTEXITCODE) { throw "git push failed" }
git log --oneline -3
