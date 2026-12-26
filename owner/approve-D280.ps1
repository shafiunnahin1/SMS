# Owner-run only: the agent must not execute this script.
# D280: the decision row after D279: saved study content is downloaded from the app's own server by a one-time token (RM.16).
# One commit; no push.
$ErrorActionPreference = 'Stop'
$repo = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $repo
git diff --cached --quiet
if ($LASTEXITCODE -ne 0) { throw 'Staging area must be empty; preserve existing staged changes.' }
git diff HEAD --quiet -- docs/LOCKED-DECISIONS.md
if ($LASTEXITCODE -ne 0) { throw 'Registry has local changes; review them first.' }
$utf8 = [Text.UTF8Encoding]::new($false)
$registry = Join-Path $repo 'docs\LOCKED-DECISIONS.md'
$content = [IO.File]::ReadAllText($registry)
$rows = @(Get-Content -LiteralPath (Join-Path $PSScriptRoot 'decision-D280-offline-download-route.md') -Encoding UTF8 | Where-Object { $_ -match '^\| D280 \|' })
if ($rows.Count -ne 1 -or $content -notmatch '(?m)^\| D279 \|' -or $content -match '(?m)^\| D280 \|') { throw 'D280 packet or registry validation failed.' }
$after = 'D279'

$nl = if ($content.Contains("`r`n")) { "`r`n" } else { "`n" }
$content = [regex]::Replace($content, "(?m)^(\| $after \|[^\r\n]*)", ('$1' + $nl + $rows[0].Replace('$', '$$')))
[IO.File]::WriteAllText($registry, $content, $utf8)
git add -- docs/LOCKED-DECISIONS.md
git commit -m "decision: D280 offline content downloaded from the app server by a one-time token (RM)" -m "Change-Request: D280"
if ($LASTEXITCODE -ne 0) { throw 'Approval commit did not complete; inspect git status.' }
Write-Host "D280 committed locally after $after. Not pushed. Run infra/guard/pre_push_guard.py first, then git push."
