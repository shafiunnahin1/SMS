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
    row = '| D327 | Public home page: several designs chosen in the admin panel, after all the owner\'s samples (owner, 2026-12-14; amends D326 (1)) | Owner approved (2026-12-14). (1) Seven home page designs in the same setting `settings.public_site.home_design`, no new table or column: classic (today\'s, the default), modern (sample 1, D326), campus (ips-landing-concept-2.html), atlas (ips-landing-concept-3.html), discover (ips-landing-concept-4.html), glossy (islamia-school-landing-page-v2.html), bright (the owner\'s liked hero style from a screenshot: a very large two-tone headline, the hero picture blending into a soft sky background, a row of colourful curved-top cards with an icon and label linking to programs, admission, notices, teachers, achievers and contact; only the style is taken, never another site\'s logo, pictures, characters or texts). (2) Chosen in the admin website settings, each with a name and a one-line description. (3) All texts and pictures load dynamically from the institution\'s own data (headline, tagline, about, hero, logo, contact incl. map and Facebook links, programs, notices, consenting teachers, founders, committee, achievers, approved parent comments, D286); a section without data is hidden; never made-up figures, sample pictures or fake comments. (4) Each design follows its sample\'s layout and section order, except: no demo login form (a link to the real login), the admission button goes to the real form and only while admission is open, no Google Maps iframe (a link only). (5) Everything else in D326 stands (no three.js, outside CDN or Google Fonts; theme colours; reduced motion; bn and en). (6) Tests per task: the values are saved and an unknown one is 422; the chosen design shows its sections; no admission button while closed; empty sections hidden; another institution unchanged. (7) Tasks in order: WEBD.2 campus, WEBD.3 atlas, WEBD.4 discover, WEBD.5 glossy, WEBD.6 bright. |' + '\n'
    def f(s):
        assert '| D327 |' not in s, 'D327 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-6]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'WEBD.1'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D327: more home page designs, chosen in the admin panel\n"
            "R21_APPROVED.update({'WEBD.2': ('D327', ['WEBD.1']), 'WEBD.3': ('D327', ['WEBD.2']), 'WEBD.4': ('D327', ['WEBD.3']), 'WEBD.5': ('D327', ['WEBD.4']), 'WEBD.6': ('D327', ['WEBD.5'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d327.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D327 home page designs chosen in admin" -m "Change-Request: D327"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D327 WEBD.2" -m "Change-Request: D327"
git push origin claude/r216-omr-d127
git log --oneline -3
