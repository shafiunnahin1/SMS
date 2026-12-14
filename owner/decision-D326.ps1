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
    row = '| D326 | Public website home page: a choosable modern design after the owner\'s sample (owner, 2026-12-14; extends D286) | Owner approved (2026-12-14). (1) Website settings get a home page design: classic (today\'s, the default) or modern; each institution chooses (`settings.public_site.home_design` = classic / modern; empty = classic; no new table or column). Only the home page changes; menus and other public pages stay. (2) The modern design follows the owner\'s sample (ips-landing-page.html): header with logo, name (and the alternate name), menu, login, language, a mobile menu; a hero with the headline and tagline, the admission button (only while admission is open) and a teachers button, beside a tilted 3D-style card with the institution\'s hero picture; a running word strip; an "everything in one place" rail of cards (teachers, notices, admission); a note for families with the latest notices; a picture gallery (the hero picture and photos of teachers who agreed to be shown, D286); a closing call to action; the footer with privacy and terms links. (3) Adapted from the sample: no three.js or any outside CDN script (G7), the 3D look is CSS only; no Google Fonts (the theme font); no fixed colours (the institution\'s theme tokens); names, pictures and texts from the institution\'s own data; the fixed lines are bn/en translations; motion off for reduced-motion users. (4) Tests: classic unchanged; modern shows its sections; no admission button while admission is closed; a teacher who did not agree is not in the gallery; another institution unchanged; 360px and desktop. (5) Task WEBD.1. |' + '\n'
    def f(s):
        assert '| D326 |' not in s, 'D326 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-5]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_TABLES.update({'RCT.3'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D326: public website home page, choosable modern design\n"
            "R21_APPROVED.update({'WEBD.1': ('D326', ['RCT.4'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d326.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D326 public home page modern design (choosable)" -m "Change-Request: D326"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D326 WEBD.1" -m "Change-Request: D326"
git push origin claude/r216-omr-d127
git log --oneline -3
