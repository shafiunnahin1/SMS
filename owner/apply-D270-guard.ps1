# Owner-run only: the agent must not execute this script. Written by the agent at the owner's request (2026-12-10).
# D270/D272 follow-up: lets the guard accept tasks CDM.1, CDM.2 (D270) and LND.3 (D272), allows CDM.1's table, and adds the ops note D270 names.
# Edits four protected files: infra/guard/agent_guard.py, infra/spec-verify/verify.py, docs/database/schema.sql, docs/ops/custom-domain-cloudflare-saas.md.
# Each edit must match exactly once, else nothing is written for that file and the script stops.
# One commit; no push. Check it with: git show --stat HEAD
$ErrorActionPreference = 'Stop'
$repo = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $repo
git diff --cached --quiet
if ($LASTEXITCODE -ne 0) { throw 'Staging area must be empty; preserve existing staged changes.' }
$utf8 = [Text.UTF8Encoding]::new($false)
$guardPath = Join-Path $repo 'infra\guard\agent_guard.py'
if ([IO.File]::ReadAllText($guardPath).Contains("'CDM.1'")) { throw 'The guard already knows CDM.1; this script has run before.' }

function Edit-Once([string]$rel, [string]$pattern, [string]$before, [string]$after) {
  $path = Join-Path $repo $rel
  $text = [IO.File]::ReadAllText($path)
  $nl = if ($text.Contains("`r`n")) { "`r`n" } else { "`n" }
  $hits = [regex]::Matches($text, $pattern)
  if ($hits.Count -ne 1) { throw "$rel : expected exactly one match, found $($hits.Count). Nothing written to it; tell the agent." }
  $m = $hits[0]
  $new = $before.Replace('{NL}', $nl) + $m.Value + $after.Replace('{NL}', $nl)
  $text = $text.Substring(0, $m.Index) + $new + $text.Substring($m.Index + $m.Length)
  [IO.File]::WriteAllText($path, $text, $utf8)
}

# 1. guard: the three tasks and CDM.1's table (inserted just before R21_CONTROLLERS)
Edit-Once 'infra\guard\agent_guard.py' '(?m)^R21_CONTROLLERS = \{' `
  ("# D270: custom domains through Cloudflare for SaaS (CDM.1 backend + institution_domains, CDM.2 screen); D272: public signups get the trial (LND.3){NL}" +
   "R21_APPROVED.update({'CDM.1': ('D270', ['LND.2']), 'CDM.2': ('D270', ['CDM.1']), 'LND.3': ('D272', ['LND.2'])}){NL}" +
   "R21_TABLES.update({'CDM.1': {'institution_domains': 'D270'}}){NL}") ''
# 2. spec verify: Cloudflare's hostname id is platform-wide (D12 allow-list)
Edit-Once 'infra\spec-verify\verify.py' "\('institution_domains','domain'\)," '' `
  "('institution_domains','cloudflare_hostname_id'),   # D270: Cloudflare's id is platform-wide{NL}                 "
# 3. schema.sql: the new column (D270 (4)), after failure_reason in institution_domains
Edit-Once 'docs\database\schema.sql' '(?m)^    failure_reason VARCHAR\(255\) NULL,(?=\r?\n    dns_verified_at TIMESTAMP NULL,)' '' `
  '{NL}    cloudflare_hostname_id VARCHAR(64) NULL UNIQUE,   -- D270: the Cloudflare for SaaS custom hostname id'
# 4. the ops note D270 adopts
Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'ops-custom-domain-cloudflare-saas.md') -Destination (Join-Path $repo 'docs\ops\custom-domain-cloudflare-saas.md')

git add -- infra/guard/agent_guard.py infra/spec-verify/verify.py docs/database/schema.sql docs/ops/custom-domain-cloudflare-saas.md
git commit -m "owner: D270/D272 guard map, institution_domains.cloudflare_hostname_id, verify allow-list, ops note" -m "Change-Request: D270"
if ($LASTEXITCODE -ne 0) { throw 'Commit did not complete; inspect git status.' }
Write-Host 'Committed locally. Not pushed. Check with: git show --stat HEAD   then: git push'
