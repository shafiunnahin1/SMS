# Owner-run only: the agent must not execute this script.
# D260: tasks SAP.6, SAP.1, SAP.2, SAP.3, SAP.4, SAP.5 (in this order, after DSH.1) in the guard, trailer D260. One commit; no push.
# Tables and controllers that SAP.1-SAP.5 need are NOT opened here; each such task asks for them separately when it starts.
$ErrorActionPreference = 'Stop'
$repo = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $repo
git diff --cached --quiet
if ($LASTEXITCODE -ne 0) { throw 'Staging area must be empty; preserve existing staged changes.' }
git diff HEAD --quiet -- infra/guard/agent_guard.py
if ($LASTEXITCODE -ne 0) { throw 'Guard has local changes; review them first.' }
$utf8 = [Text.UTF8Encoding]::new($false)
$registry = [IO.File]::ReadAllText((Join-Path $repo 'docs\LOCKED-DECISIONS.md'))
$guard = Join-Path $repo 'infra\guard\agent_guard.py'
$g = [IO.File]::ReadAllText($guard)
$t1 = "'DSH.1': ('D253', ['FNT.1'])"; $t2 = "'DSH.1': ['D253']"
if ($registry -notmatch '(?m)^\| D260 \|') { throw 'Run owner\approve-D260.ps1 first (D260 row missing).' }
if ($g.Contains("'SAP.") -or -not $g.Contains($t1) -or -not $g.Contains($t2)) { throw 'Guard validation failed.' }
$a = "'SAP.6': ('D260', ['DSH.1']), 'SAP.1': ('D260', ['SAP.6']), 'SAP.2': ('D260', ['SAP.1']), 'SAP.3': ('D260', ['SAP.2']), 'SAP.4': ('D260', ['SAP.3']), 'SAP.5': ('D260', ['SAP.4'])"
$r = "'SAP.6': ['D260'], 'SAP.1': ['D260'], 'SAP.2': ['D260'], 'SAP.3': ['D260'], 'SAP.4': ['D260'], 'SAP.5': ['D260']"
$g = $g.Replace($t1, "$t1, $a").Replace($t2, "$t2, $r")
[IO.File]::WriteAllText($guard, $g, $utf8)
python infra/guard/test_guard.py
if ($LASTEXITCODE -ne 0) { git checkout -- infra/guard/agent_guard.py; throw 'Guard self-test failed; the change was undone.' }
git add -- infra/guard/agent_guard.py
git commit -m "guard: D260 SAP.1-SAP.6" -m "Change-Request: D260"
if ($LASTEXITCODE -ne 0) { throw 'Guard commit did not complete; inspect git status.' }
Write-Host 'D260 guard committed locally. Not pushed. Run infra/guard/pre_push_guard.py first, then git push.'
