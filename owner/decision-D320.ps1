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
    row = '| D320 | Automatic renewal of module subscriptions from the wallet; D288 prices loaded into module_prices (owner, 2026-12-14; amends D218 (4) "nothing is taken automatically") | Owner approved (2026-12-14). (1) Auto-renewal, on by default for every institution; the admin can switch it off on `/admin/subscription` (one setting per institution, not per module). (2) Once a day (the existing 00:40 job, Asia/Dhaka), for every paid module whose paid period or trial ends within the next 3 days and that is not cancelled: the server prices the next period with the existing quote (same cycle as the last period; a trial-only module renews monthly; running coupon applied), and if the wallet holds the whole amount, takes it in one transaction exactly as "pay from wallet" does (ledger type `subscription`, `payments.method = wallet`, one invoice with all of that institution\'s due modules). Never below zero, never part of an invoice. (3) Short balance: nothing is taken; the admins get the existing notice with the amount needed; the job tries again each day; once the period ends, D187 (3) grace (7 days) and read-only follow unchanged; a later top-up is picked up by the next daily run, and "pay from wallet" by hand still works. (4) Reminder 7 days before a period ends: admins are notified of the coming amount and the wallet balance (in-app; SMS only if the institution\'s SMS setting allows, charged as usual). (5) Prices: a seeder/command loads the D288 class prices from `docs/pricing/settings.json` + `modules.csv` into `module_prices` as new rows (append-only, effective from the run; free modules 0); the Super Admin can still change any price afterwards. Existing paid periods are not repriced. (6) No new table; one new column `institutions.auto_renew BOOLEAN NOT NULL DEFAULT TRUE` (migration + schema.sql under this decision). Amounts Decimal / integer paisa, half up (G9); financial rows append-only (D32). (7) Tests with fakes only: renews when the wallet is enough, nothing taken when short, switched off means nothing taken, one invoice for several modules, no double charge on a second run the same day, another institution untouched. (8) Tasks: BIL.1 (column, setting, daily renewal, reminder, tests), BIL.2 (D288 prices into module_prices), BIL.3 (switch and next-renewal line on /admin/subscription, bn/en). |\n'
    def f(s):
        assert '| D320 |' not in s, 'D320 exists already'
        i = s.index('| D319 |'); j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'NGX.1': ('D319', ['AFL.1'])})"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D320: automatic renewal from the wallet, D288 prices into module_prices\n"
            "R21_APPROVED.update({'BIL.1': ('D320', ['NGX.1']), 'BIL.2': ('D320', ['BIL.1']), 'BIL.3': ('D320', ['BIL.2'])})\n"
            "R21_TABLES.update({'BIL.1': {'institutions': 'D320'}})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d320.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D320 automatic renewal from the wallet, D288 prices" -m "Change-Request: D320"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D320 BIL.1 BIL.2 BIL.3" -m "Change-Request: D320"
git push origin claude/r216-omr-d127
git log --oneline -3
