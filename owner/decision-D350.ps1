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
    row = '| D350 | Page guide pop-up on every menu page, dismissal kept on the server (GDE.2-GDE.7) (owner, 2026-12-16; refines D317 (G), D337 (6)) | Owner approved (2026-12-16, owner/decision-D350.md). (1) Every menu page opens its guide as a pop-up by default; the pop-up has a box do not show this page automatically, kept per user and page on the server (any device); a guide button on the page always opens it once; unticking turns automatic showing back on; a new guide text version shows it once again. (2) Detailed text: 4-6 steps, 3 common mistakes, previous and next page for admin, teacher, officer and accountant pages; short for parent and student pages; bn and en. (3) Six tasks in order: GDE.2 page_guides table, super admin page, pop-up, server dismissal, a test that every menu page has a guide (unwritten pages in a pending list that later tasks empty) and the first admin pages; GDE.3 and GDE.4 the other admin pages; GDE.5 teacher; GDE.6 officer and accountant; GDE.7 parent and student, pending list empty. (4) Guide texts live in the database, one platform-wide set (no institution_id, like PlatformSetting): new append-only table page_guides (page_key 60 unique, title, steps and mistakes in bn and en as TEXT one item per line, version, updated_by, timestamps). A new super admin menu item Page guides lists every page (role, written or empty, last change) with search and a bn and en edit form; only the super admin edits; each save raises version and is audited. The agent writes the first texts in a seeder that only fills empty pages and never overwrites an edited text. Previous and next links stay in code; a page without a text shows no pop-up. GET /page-guides/{page} for any signed-in user; GET /platform/page-guides and PUT /platform/page-guides/{page} super admin only. (4b) New append-only table guide_dismissals (institution_id, user_id, page_key 60, text_version 16, timestamps, one row per user and page; deleting a row re-enables, not a money row). GET /guide-dismissals, PUT and DELETE /guide-dismissals/{page}, any signed-in user for self only, tenant scoped. (5) Test changed by D350: PageGuide.test.jsx opening step follows the pop-up, every assert kept. Tasks: GDE.2-GDE.7. |' + '\n'
    def f(s):
        assert '| D350 |' not in s, 'D350 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-9]|3[0-9]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'YE.4'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D350: page guide pop-up on every menu page (GDE.2-GDE.7)\n"
            "R21_APPROVED.update({'GDE.2': ('D350', ['YE.4']), 'GDE.3': ('D350', ['GDE.2']), 'GDE.4': ('D350', ['GDE.3']), 'GDE.5': ('D350', ['GDE.4']), 'GDE.6': ('D350', ['GDE.5']), 'GDE.7': ('D350', ['GDE.6'])})\n"
            "R21_TABLES.update({'GDE.2': {'page_guides': 'D350', 'guide_dismissals': 'D350'}})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d350.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D350 page guide pop-up (GDE.2-GDE.7)" -m "Change-Request: D350"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D350 GDE.2-GDE.7" -m "Change-Request: D350"
git push origin claude/r216-omr-d127
git log --oneline -3
