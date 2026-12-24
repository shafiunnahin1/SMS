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
    row = '| D360 | Fewer menus, every page printable, every guide in full (MENU.1 to MENU.3) (owner, 2026-12-24; amends D312 page keys) | Owner approved (2026-12-24): (1) pages that do the same work become one page: the second teacher payment menu (same page twice) is removed; the receipts tab inside the dues page and the receipts page become one; installments move into the dues page; the five accounting pages (vouchers, chart of accounts, budgets, bank reconciliation, reports) become one Accounting page with tabs; waivers, refunds and scholarships become one page with tabs; the same rule is applied menu by menu to the other menus, one menu per task. An old link opens the new page, and a page grant held for an old page carries over to the page that now holds it, so nobody gains or loses access. (2) every page has Print, PDF, JPG and Share buttons that lay the page out on A4 sheets with the institution name and date on top, like the receipt and cash book. (3) every page guide says what the page is for, how to use it step by step and how to print it. Rules unchanged: D32 money rows never deleted, D33 payroll stays sensitive, grants stay with the real admin. | MENU.1-MENU.3 |\n'
    def f(s):
        assert '| D360 |' not in s, 'D360 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3[0-9][0-9] \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'PGR.1': ('D359'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D360: fewer menus, print everywhere, full guides\n"
            "R21_APPROVED.update({'MENU.1': ('D360', ['PGR.1']), 'MENU.2': ('D360', ['MENU.1']), 'MENU.3': ('D360', ['MENU.2'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d360.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D360 fewer menus, print on every page, full guides (MENU.1-3)" -m "Change-Request: D360"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D360 MENU.1-3" -m "Change-Request: D360"
git push origin claude/r216-omr-d127
git log --oneline -3
