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
    row = ("| D292 | Own profile: where the fields live, OTP, what teachers show publicly (owner, 2026-12-12; refines D287 (3), amends D286 for teacher cards) | Owner approved (2026-12-12). "
           "(1) New nullable columns: users.address TEXT, users.qualification TEXT (staff and admin; a teacher's qualification stays teachers.qualification), "
           "users.bio TEXT (the private profile bio, shown only inside the system); otp_tokens.purpose VARCHAR(20) and otp_tokens.target VARCHAR(100) "
           "(the pending new phone or email); teachers.public_fields JSON (which optional fields the teacher shows on the public site). One new migration; "
           "schema.sql is updated in the same task. (2) A changed phone or email is saved only after an OTP sent to the NEW phone or email is entered; the old "
           "phone or email only gets a notice that it changed. The phone OTP SMS uses the institution's SMS credit; with no credit the phone cannot be changed "
           "(email still can). (3) Public teacher cards (D286): the admin decides whether a teacher is listed (show_public, unchanged). A listed teacher always "
           "shows name, designation and email (the institution's contact when the teacher has no email) and the photo, or a blank avatar when there is none. "
           "Qualification, bio and phone are shown only when the teacher turns each on in their own profile; the address is never shown. When the teacher turns "
           "the bio on, their own bio is shown instead of the admin's public_bio. WEB.1 builds the public card on these rules. (4) Task PRF.1 (D287 (3) with "
           "these rules); docs/AUTHORIZATION.md is updated in the same task. Commits carry `Change-Request: D292`. |\n")
    def f(s):
        assert '| D292 |' not in s, 'D292 exists already'
        i = s.index('| D291 |'); j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'PRC.3':"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + "# D292: own profile fields, OTP, public teacher fields (PRF.1)\nR21_APPROVED.update({'PRF.1': ('D292', ['TSA.1'])})\nR21_TABLES.update({'PRF.1': {'users': 'D292', 'otp_tokens': 'D292', 'teachers': 'D292'}})\n" + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d292.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D292 own profile fields and public teacher fields" -m "Change-Request: D292"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D292 PRF.1" -m "Change-Request: D292"
git push origin claude/r216-omr-d127
git log --oneline -3
