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
    row = """| D390 | Wallet: recharge for cash handed over, gift balance and gift coupons, opening balances, a self-registered teacher's own wallet (GIFT.1-GIFT.3, TCH.1, TCH.2) (owner, 2026-12-29; extends D218, D380, D165 and D66) | Owner approved (owner/decision-D390.md; approved by running owner/decision-D390.ps1; asked for in chat, 2026-12-29). (1) GIFT.1, after QBUP.2: the Super Admin credits a wallet at once for cash handed over. A student of an institution is found by student ID, name or mobile, a self-registered student or teacher by mobile, an institution by name, without choosing an institution first; every match is shown, and name, ID, institution and class are confirmed before the amount. Credited once, owner notified, append-only (D32); a mistake is put right by a reverse row, never more than the balance. Only cash for an institution's own wallet is written as its expense (as D380, method cash), and its reversal with it (amends D380 (1) "never cash"). (2) GIFT.2, after GIFT.1: every wallet has a gift balance beside the real one, with its own append-only ledger. It pays only for the question bank and module bills, not for SMS, domains or the online-exam camera fee, and is never paid out. A purchase takes the gift money first, the rest from the real balance; a refund goes back where it came from. The writer's share is reckoned on the part paid with real money only, and the writers' page says so. Gift money is no expense of the institution and is shown apart from real income. (3) Gift coupons: the Super Admin sets the amount, the number of uses, the last day and for whom (institution, teacher, student or all); the possible total cost is shown before; once per wallet; can be stopped, money already given stays; wrong codes are throttled. A guardian's coupon goes to the chosen child's wallet; the institution's is entered by the admin or who holds the wallet page. Discount coupons stay as they are. (4) GIFT.3, after GIFT.2: opening balances for institutions, self-registered teachers and students, each with amount, first and last day, total budget and on/off, paid into the gift balance once, only to accounts created in that time: an institution on approval, a teacher on registration, a student on first sign-in; a self-registered account once per mobile number; the offer stops when the budget is used up. (5) TCH.1, after GIFT.3: a teacher registers on the central host with name, mobile verified by the existing OTP and password, without approval, and has a personal wallet at once (manual request, bKash and coupons as a student's); these accounts live under one platform institution of the new type `teachers`, as D165 does with `learners`. (6) TCH.2, after TCH.1: such a teacher buys questions from that wallet at the institutions' prices and makes papers; purchases and papers are only their own. Teachers and staff inside an institution get no wallet. (7) New tables wallet_gift_transactions, wallet_gift_coupons, wallet_gift_redemptions, wallet_welcome_offers, qb_teacher_unlocks; new columns institutions.gift_balance, user_wallets.gift_balance, payments.gift_amount; new values institutions.institution_type `teachers`, qb_writer_earnings.source `teacher_unlock`. No new package; no permission to deploy or to change live data. |""" + '\n'
    def f(s):
        assert '| D390 |' not in s, 'D390 exists already'
        i = s.index('\n| D389 |') + 1; j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        i = s.index("R21_CONTROLLERS.update({'QBUP.1'"); j = s.index('\n', i) + 1
        return s[:j] + ("# D390: cash recharge, gift balance and coupons, opening balances, self-registered teachers\n"
            "R21_APPROVED.update({'GIFT.1': ('D390', ['QBUP.2']), 'GIFT.2': ('D390', ['GIFT.1']), 'GIFT.3': ('D390', ['GIFT.2']), 'TCH.1': ('D390', ['GIFT.3']), 'TCH.2': ('D390', ['TCH.1'])})\n"
            "R21_TABLES.update({'GIFT.2': {t: 'D390' for t in ('wallet_gift_transactions', 'wallet_gift_coupons', 'wallet_gift_redemptions', 'institutions', 'user_wallets', 'payments')}, 'GIFT.3': {'wallet_welcome_offers': 'D390'},\n"
            "    'TCH.1': {'institutions': 'D390'}, 'TCH.2': {'qb_teacher_unlocks': 'D390', 'qb_writer_earnings': 'D390'}})\n"
            "R21_CONTROLLERS.update({'GIFT.1': {'CashRechargeController': 'D390'}, 'GIFT.2': {'GiftCouponController': 'D390', 'GiftCouponRedeemController': 'D390'}, 'GIFT.3': {'WelcomeOfferController': 'D390'},\n"
            "    'TCH.1': {'TeacherRegistrationController': 'D390'}, 'TCH.2': {'TeacherQuestionBankController': 'D390'}})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d390.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D390 cash recharge, gift balance, opening balances, teacher wallet" -m "Change-Request: D390"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D390 GIFT.1-GIFT.3, TCH.1, TCH.2" -m "Change-Request: D390"
git push origin claude/r216-omr-d127
git log --oneline -3
