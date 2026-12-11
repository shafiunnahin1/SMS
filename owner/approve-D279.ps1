# Owner-run only: the agent must not execute this script.
# D279: the decision row after D278: a student's dues on the admin's / accountant's phone, looked up when opened (RM.2).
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
$rows = @(Get-Content -LiteralPath (Join-Path $PSScriptRoot 'decision-D279-student-dues-on-open.md') -Encoding UTF8 | Where-Object { $_ -match '^\| D279 \|' })
if ($rows.Count -ne 1 -or $content -notmatch '(?m)^\| D278 \|' -or $content -match '(?m)^\| D279 \|') { throw 'D279 packet or registry validation failed.' }
$after = 'D278'

$nl = if ($content.Contains("`r`n")) { "`r`n" } else { "`n" }
$content = [regex]::Replace($content, "(?m)^(\| $after \|[^\r\n]*)", ('$1' + $nl + $rows[0].Replace('$', '$$')))
[IO.File]::WriteAllText($registry, $content, $utf8)
git add -- docs/LOCKED-DECISIONS.md
git commit -m "decision: D279 a students dues on the phone when opened (RM)" -m "Change-Request: D279"
if ($LASTEXITCODE -ne 0) { throw 'Approval commit did not complete; inspect git status.' }
Write-Host "D279 committed locally after $after. Not pushed. Run infra/guard/pre_push_guard.py first, then git push."
