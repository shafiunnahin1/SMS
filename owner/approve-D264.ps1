# Owner-run only: the agent must not execute this script.
# D264: (1) the decision row after D263, (2) the guard: task WQR.3 (after WQR.2), trailer D264, and the table
# wallet_recharge_requests plus the two wallet controllers opened for WQR.1 (D263) and WQR.3 (D264). Two commits; no push.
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
$rows = @(Get-Content -LiteralPath (Join-Path $PSScriptRoot 'decision-D264-wallet-payment-channels.md') -Encoding UTF8 | Where-Object { $_ -match '^\| D264 \|' })
$t1 = "'WQR.2': ('D263', ['WQR.1'])"; $t2 = "'WQR.2': ['D263']"
$tt = "'WAL.1': {'wallet_recharge_requests': 'D218'}"
$tc = "'WAL.1': {'WalletRechargeController': 'D218', 'SuperWalletRechargeController': 'D218'}"
if ($rows.Count -ne 1 -or $content -notmatch '(?m)^\| D263 \|' -or $content -match '(?m)^\| D264 \|') { throw 'D264 packet or registry validation failed.' }
if ($g.Contains("'WQR.3'") -or -not $g.Contains($t1) -or -not $g.Contains($t2) -or -not $g.Contains($tt) -or -not $g.Contains($tc)) { throw 'Guard validation failed.' }

$nl = if ($content.Contains("`r`n")) { "`r`n" } else { "`n" }
$content = [regex]::Replace($content, "(?m)^(\| D263 \|[^\r\n]*)", ('$1' + $nl + $rows[0].Replace('$', '$$')))
[IO.File]::WriteAllText($registry, $content, $utf8)
git add -- docs/LOCKED-DECISIONS.md
git commit -m "decision: D264 wallet top-up account number and QR for each method" -m "Change-Request: D264"
if ($LASTEXITCODE -ne 0) { throw 'Approval commit did not complete; inspect git status.' }

$g = $g.Replace($t1, "$t1, 'WQR.3': ('D264', ['WQR.2'])").Replace($t2, "$t2, 'WQR.3': ['D264']")
$g = $g.Replace($tt, "$tt, 'WQR.1': {'wallet_recharge_requests': 'D263'}")
$g = $g.Replace($tc, "$tc, 'WQR.1': {'WalletRechargeController': 'D263', 'SuperWalletRechargeController': 'D263'}, 'WQR.3': {'WalletRechargeController': 'D264', 'SuperWalletRechargeController': 'D264'}")
[IO.File]::WriteAllText($guard, $g, $utf8)
python infra/guard/test_guard.py
if ($LASTEXITCODE -ne 0) { git checkout -- infra/guard/agent_guard.py; throw 'Guard self-test failed; the change was undone.' }
git add -- infra/guard/agent_guard.py
git commit -m "guard: D264 WQR.3, and WQR.1's wallet table and controllers (D263)" -m "Change-Request: D264"
if ($LASTEXITCODE -ne 0) { throw 'Guard commit did not complete; inspect git status.' }
Write-Host 'D264 committed locally. Not pushed. Run infra/guard/pre_push_guard.py first, then git push.'
