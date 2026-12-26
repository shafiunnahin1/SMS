$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127
if (-not (Select-String -Quiet -Path docs\LOCKED-DECISIONS.md -Pattern "\| D288 \|")) { throw "Run owner\decision-D288.ps1 first" }
$py = @'
import io, sys
def rw(p, f):
    s = io.open(p, encoding='utf-8', newline='').read(); t = f(s)
    assert t != s, p; io.open(p, 'w', encoding='utf-8', newline='').write(t)
step = sys.argv[1]
if step == 'decision':
    row = ("| D289 | A downloadable brochure PDF for head teachers and managing committees on the main snlms.com page (owner, 2026-12-12) | Owner approved (2026-12-12). "
           "A static A4 PDF (black-and-white print, SolaimanLipi for Bengali and Times New Roman for English, built from LaTeX) is kept at frontend/public/downloads/snlms-brochure-bn.pdf: "
           "what the software does, its benefits, the prices of D288 (all modules 5,000 a month; core package 1,920) and each module's monthly price from docs/pricing/modules.csv. "
           "Its LaTeX source and build script live in docs/pricing/brochure/. The central landing page (snlms.com only, not tenant sites) gets one download link in its header and module section, text in bn and en. "
           "When prices change the PDF is rebuilt in the same task. Task PUBDOC.1 (depends on PRC.3). Commits carry `Change-Request: D289`. |\n")
    def f(s):
        assert '| D289 |' not in s, 'D289 exists already'
        i = s.index('| D288 |'); j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'PRC.3':"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D289: brochure PDF on the central landing page (PUBDOC.1)\n"
                        "R21_APPROVED.update({'PUBDOC.1': ('D289', ['PRC.3'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d289.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D289 brochure PDF on snlms.com" -m "Change-Request: D289"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D289 PUBDOC.1" -m "Change-Request: D289"
git push origin claude/r216-omr-d127
git log --oneline -3
