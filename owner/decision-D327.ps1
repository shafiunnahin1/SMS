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
    row = '| D327 | Public home page: a third design, "campus", after the owner\'s second sample (owner, 2026-12-14; amends D326 (1)) | Owner approved (2026-12-14). (1) The home page design has three values: classic (today\'s, the default), modern (the first sample, D326) and campus (the second sample ips-landing-concept-2.html); the same setting `settings.public_site.home_design`; no new table or column. (2) The campus design, a bright editorial layout in the sample\'s order: hero (headline, tagline, the admission button only while admission is open, a teachers button) beside the hero picture in a curved frame; an introduction (the institution\'s about text when set); a learning journey of four steps (curiosity, practice, confidence, potential); useful links (admission, notices, teachers); news (the latest notices, on a dark band); a gallery (the hero picture and photos of teachers who agreed to be shown, D286); one school, many people (links to teachers, founders and committee, achievers and former staff); one published parent comment when there is one; a closing call to action. (3) Everything else in D326 stands (no three.js, outside CDN or Google Fonts; colours from the theme; the institution\'s own texts and pictures; motion off for reduced-motion users). (4) Tests: the three values are saved, an unknown value is 422; campus shows its sections; no admission button while admission is closed; no comment section without a comment; another institution unchanged. (5) Task WEBD.2 after WEBD.1. |' + '\n'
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
        return s[:j] + ("# D327: a third home page design, campus\n"
            "R21_APPROVED.update({'WEBD.2': ('D327', ['WEBD.1'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d327.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D327 home page campus design" -m "Change-Request: D327"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D327 WEBD.2" -m "Change-Request: D327"
git push origin claude/r216-omr-d127
git log --oneline -3
