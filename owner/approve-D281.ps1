# Owner-run only: the agent must not execute this script.
# D281: institutions buy a new (non-.bd) domain from the Domain page through Cloudflare Registrar, paid from the wallet (CDM.3, CDM.4).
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
$rows = @(Get-Content -LiteralPath (Join-Path $PSScriptRoot 'decision-D281-buy-domain-cloudflare.md') -Encoding UTF8 | Where-Object { $_ -match '^\| D281 \|' })
if ($rows.Count -ne 1 -or $content -notmatch '(?m)^\| D279 \|' -or $content -match '(?m)^\| D281 \|') { throw 'D281 packet or registry validation failed.' }
# after D280 when that decision is already approved, else after D279
$after = if ($content -match '(?m)^\| D280 \|') { 'D280' } else { 'D279' }

$nl = if ($content.Contains("`r`n")) { "`r`n" } else { "`n" }
$content = [regex]::Replace($content, "(?m)^(\| $after \|[^\r\n]*)", ('$1' + $nl + $rows[0].Replace('$', '$$')))
[IO.File]::WriteAllText($registry, $content, $utf8)
git add -- docs/LOCKED-DECISIONS.md
git commit -m "decision: D281 buy a domain from the Domain page through Cloudflare Registrar, paid from the wallet" -m "Change-Request: D281"
if ($LASTEXITCODE -ne 0) { throw 'Approval commit did not complete; inspect git status.' }
Write-Host "D281 committed locally after $after. Not pushed. Run infra/guard/pre_push_guard.py first, then git push."
