# Owner-run only: the agent must not execute this script.
# D265: (1) the decision row after D264, (2) the guard: tasks BKM.1 (after WQR.3) and BKM.2 (after BKM.1), trailer D265,
# and the table platform_settings for BKM.1's data migration. Two commits; no push.
$ErrorActionPreference = 'Stop'
$repo = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $repo
git diff --cached --quiet
if ($LASTEXITCODE -ne 0) { throw 'Staging area must be empty; preserve existing staged changes.' }
git diff HEAD --quiet -- docs/LOCKED-DECISIONS.md infra/guard/agent_guard.py
if ($LASTEXITCODE -ne 0) { throw 'Registry or guard has local changes; review them first.' }
$utf8 = [Text.UTF8Encoding]::new($false)
$registry = Join-Path $repo 'docs\LOCKED-DECISIONS.md'
$guard = Join-Path $repo 'infra\guard\agent_guard.py'
$content = [IO.File]::ReadAllText($registry)
$g = [IO.File]::ReadAllText($guard)
$rows = @(Get-Content -LiteralPath (Join-Path $PSScriptRoot 'decision-D265-bkash-live-and-sandbox.md') -Encoding UTF8 | Where-Object { $_ -match '^\| D265 \|' })
$t1 = "'WQR.3': ('D264', ['WQR.2'])"; $t2 = "'WQR.3': ['D264']"
$tt = "'WQR.1': {'wallet_recharge_requests': 'D263'}"
if ($rows.Count -ne 1 -or $content -notmatch '(?m)^\| D264 \|' -or $content -match '(?m)^\| D265 \|') { throw 'D265 packet or registry validation failed.' }
if ($g.Contains("'BKM.1'") -or -not $g.Contains($t1) -or -not $g.Contains($t2) -or -not $g.Contains($tt)) { throw 'Guard validation failed.' }

$nl = if ($content.Contains("`r`n")) { "`r`n" } else { "`n" }
$content = [regex]::Replace($content, "(?m)^(\| D264 \|[^\r\n]*)", ('$1' + $nl + $rows[0].Replace('$', '$$')))
[IO.File]::WriteAllText($registry, $content, $utf8)
git add -- docs/LOCKED-DECISIONS.md
git commit -m "decision: D265 bKash live and sandbox settings side by side" -m "Change-Request: D265"
if ($LASTEXITCODE -ne 0) { throw 'Approval commit did not complete; inspect git status.' }

$g = $g.Replace($t1, "$t1, 'BKM.1': ('D265', ['WQR.3']), 'BKM.2': ('D265', ['BKM.1'])").Replace($t2, "$t2, 'BKM.1': ['D265'], 'BKM.2': ['D265']")
$g = $g.Replace($tt, "$tt, 'BKM.1': {'platform_settings': 'D265'}")
[IO.File]::WriteAllText($guard, $g, $utf8)
python infra/guard/test_guard.py
if ($LASTEXITCODE -ne 0) { git checkout -- infra/guard/agent_guard.py; throw 'Guard self-test failed; the change was undone.' }
git add -- infra/guard/agent_guard.py
git commit -m "guard: D265 BKM.1, BKM.2 and BKM.1's platform_settings data migration" -m "Change-Request: D265"
if ($LASTEXITCODE -ne 0) { throw 'Guard commit did not complete; inspect git status.' }
Write-Host 'D265 committed locally. Not pushed. Run infra/guard/pre_push_guard.py first, then git push.'
