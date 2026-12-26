# Owner-run only: the agent must not execute this script.
# D263: (1) the decision row after D262, (2) tasks WQR.1 (after LOGO.1) and WQR.2 (after WQR.1) in the guard, trailer D263. Two commits; no push.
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
$rows = @(Get-Content -LiteralPath (Join-Path $PSScriptRoot 'decision-D263-wallet-page-bangla-qr.md') -Encoding UTF8 | Where-Object { $_ -match '^\| D263 \|' })
$t1 = "'LOGO.1': ('D262', ['SAP.6'])"; $t2 = "'LOGO.1': ['D262']"
if ($rows.Count -ne 1 -or $content -notmatch '(?m)^\| D262 \|' -or $content -match '(?m)^\| D263 \|') { throw 'D263 packet or registry validation failed.' }
if ($g.Contains("'WQR.1'") -or -not $g.Contains($t1) -or -not $g.Contains($t2)) { throw 'Guard validation failed.' }

$nl = if ($content.Contains("`r`n")) { "`r`n" } else { "`n" }
$content = [regex]::Replace($content, "(?m)^(\| D262 \|[^\r\n]*)", ('$1' + $nl + $rows[0].Replace('$', '$$')))
[IO.File]::WriteAllText($registry, $content, $utf8)
git add -- docs/LOCKED-DECISIONS.md
git commit -m "decision: D263 wallet page bKash button, Bangla QR and ledger" -m "Change-Request: D263"
if ($LASTEXITCODE -ne 0) { throw 'Approval commit did not complete; inspect git status.' }

$g = $g.Replace($t1, "$t1, 'WQR.1': ('D263', ['LOGO.1']), 'WQR.2': ('D263', ['WQR.1'])").Replace($t2, "$t2, 'WQR.1': ['D263'], 'WQR.2': ['D263']")
[IO.File]::WriteAllText($guard, $g, $utf8)
python infra/guard/test_guard.py
if ($LASTEXITCODE -ne 0) { git checkout -- infra/guard/agent_guard.py; throw 'Guard self-test failed; the change was undone.' }
git add -- infra/guard/agent_guard.py
git commit -m "guard: D263 WQR.1-WQR.2" -m "Change-Request: D263"
if ($LASTEXITCODE -ne 0) { throw 'Guard commit did not complete; inspect git status.' }
Write-Host 'D263 committed locally. Not pushed. Run infra/guard/pre_push_guard.py first, then git push.'
