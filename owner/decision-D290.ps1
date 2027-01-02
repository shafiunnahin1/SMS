$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127
$py = @'
import io, sys
def rw(p, f):
    s = io.open(p, encoding='utf-8', newline='').read(); t = f(s)
    assert t != s, p; io.open(p, 'w', encoding='utf-8', newline='').write(t)
step = sys.argv[1]
if step == 'decision':
    row = ("| D290 | Second way to pay: buy modules once and rent storage (owner, 2026-12-12; amends D47 for this plan only) | Owner approved (2026-12-12). "
           "An institution chooses one of two plans. (1) Monthly plan, unchanged (D288: every module together 5,000 a month); its storage stays unlimited as in D47. "
           "(2) Purchase plan: each module is bought once on the hosted platform at its monthly price x 30 (class A 1,200, B 3,900, C 7,800; free modules stay free; "
           "every module together 1,50,000; core package 57,600), plus storage rent. Storage rent: the first 1 GB costs 300 a month, each further GB 100 a month "
           "(2 GB 400, 3 GB 500, 10 GB 1,200), upgraded 1 GB at a time; or yearly at ten months' price (1 GB 3,000, each further GB 1,000). When a purchase-plan "
           "institution's storage is full, new photos and file uploads are refused and everything else keeps working; the admin is told to upgrade; no automatic "
           "upgrade or surprise bill. (3) Task PRC.4 (docs/pricing only: price settings, both price PDFs and the brochure of D289 show both plans; checks and "
           "verify.py pass). Measuring each institution's storage, refusing uploads when full, the upgrade page and purchase billing are later tasks that need their "
           "own refined decision (schema and routes) before anyone builds them. Commits carry `Change-Request: D290`. |\n")
    def f(s):
        assert '| D290 |' not in s, 'D290 exists already'
        i = s.index('| D289 |'); j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'PUBDOC.1':"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + "# D290: purchase plan (modules once, storage rent) in the price files (PRC.4)\nR21_APPROVED.update({'PRC.4': ('D290', ['PUBDOC.1'])})\n" + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d290.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D290 purchase plan and storage rent" -m "Change-Request: D290"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D290 PRC.4" -m "Change-Request: D290"
git push origin claude/r216-omr-d127
git log --oneline -3
