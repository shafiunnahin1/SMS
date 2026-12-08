# Owner-run only: the agent must not execute this script.
# D254: (1) the decision row after D253, (2) runs-on: ubuntu-latest -> ubuntu-24.04 in every workflow. Two commits; no push.
$ErrorActionPreference = 'Stop'
$repo = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $repo
git diff --cached --quiet
if ($LASTEXITCODE -ne 0) { throw 'Staging area must be empty; preserve existing staged changes.' }
$files = @(Get-ChildItem -LiteralPath (Join-Path $repo '.github\workflows') -Filter '*.yml' | ForEach-Object { $_.FullName }) + @(Join-Path $repo 'infra\github-actions-guard.yml')
git diff HEAD --quiet -- docs/LOCKED-DECISIONS.md .github/workflows infra/github-actions-guard.yml
if ($LASTEXITCODE -ne 0) { throw 'Registry or workflows have local changes; review them first.' }
$utf8 = [Text.UTF8Encoding]::new($false)
$registry = Join-Path $repo 'docs\LOCKED-DECISIONS.md'
$content = [IO.File]::ReadAllText($registry)
$rows = @(Get-Content -LiteralPath (Join-Path $PSScriptRoot 'decision-D254-ci-runner.md') -Encoding UTF8 | Where-Object { $_ -match '^\| D254 \|' })
if ($rows.Count -ne 1 -or $content -notmatch '(?m)^\| D253 \|' -or $content -match '(?m)^\| D254 \|') { throw 'Run approve-D253.ps1 first (D253 row missing) or D254 already present.' }
$nl = if ($content.Contains("`r`n")) { "`r`n" } else { "`n" }
$content = [regex]::Replace($content, "(?m)^(\| D253 \|[^\r\n]*)", ('$1' + $nl + $rows[0].Replace('$', '$$')))
[IO.File]::WriteAllText($registry, $content, $utf8)
git add -- docs/LOCKED-DECISIONS.md
git commit -m "decision: D254 CI runners pinned to ubuntu-24.04" -m "Change-Request: D254"
if ($LASTEXITCODE -ne 0) { throw 'Approval commit did not complete; inspect git status.' }
foreach ($f in $files) {
  $t = [IO.File]::ReadAllText($f)
  [IO.File]::WriteAllText($f, $t.Replace('runs-on: ubuntu-latest', 'runs-on: ubuntu-24.04'), $utf8)
}
git add -- .github/workflows infra/github-actions-guard.yml
git commit -m "ci: run every job on ubuntu-24.04 (D254)" -m "Change-Request: D254"
if ($LASTEXITCODE -ne 0) { throw 'Workflow commit did not complete; inspect git status.' }
Write-Host 'D254 committed locally. Not pushed. Run infra/guard/pre_push_guard.py first, then git push.'
