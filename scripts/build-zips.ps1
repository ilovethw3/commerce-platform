#!/usr/bin/env pwsh
<#
.SYNOPSIS
    Commerce Platform — Release ZIP Packaging Script (Windows PowerShell, P1-01)
.DESCRIPTION
    Builds three independent WordPress installable ZIP packages strictly from a
    committed Git Commit (single source of truth):
      - release/commerce-base.zip
      - release/commerce-general.zip
      - release/cozy-multi-language.zip
#>

[CmdletBinding()]
param(
    [string]$Commit = ""
)

$ErrorActionPreference = "Stop"

$RepoRoot = Resolve-Path (Join-Path $PSScriptRoot "..")
Push-Location $RepoRoot

try {
    if ([string]::IsNullOrWhiteSpace($Commit)) {
        $Dirty = git status --porcelain
        if ($Dirty) {
            throw "Git working tree has uncommitted changes. Commit first or pass -Commit <hash>."
        }
        $Commit = "HEAD"
    }

    $CommitHash = (git rev-parse --verify "${Commit}^{commit}").Trim()
    $CommitShort = (git rev-parse --short $CommitHash).Trim()

    $ReleaseDir = Join-Path $RepoRoot "release"
    if (Test-Path $ReleaseDir) {
        Remove-Item -Recurse -Force $ReleaseDir
    }
    New-Item -ItemType Directory -Path $ReleaseDir | Out-Null

    $Targets = @(
        @{ Name = "commerce-base";       RepoPath = "themes/commerce-base" },
        @{ Name = "commerce-general";    RepoPath = "themes/commerce-general" },
        @{ Name = "commerce-fashion";    RepoPath = "themes/commerce-fashion" },
        @{ Name = "cozy-multi-language"; RepoPath = "plugins/cozy-multi-language" },
        @{ Name = "commerce-core";       RepoPath = "plugins/commerce-core" }
    )

    $Built = @()
    $Checksums = @()

    foreach ($t in $Targets) {
        $Exists = git ls-tree -d $CommitHash $t.RepoPath
        if (-not $Exists) {
            Write-Host "SKIP: $($t.RepoPath) does not exist in commit $CommitShort"
            continue
        }

        $OutZip = Join-Path $ReleaseDir "$($t.Name).zip"
        git archive --format=zip --prefix="$($t.Name)/" -o $OutZip "${CommitHash}:$($t.RepoPath)"
        $Hash = (Get-FileHash -Path $OutZip -Algorithm SHA256).Hash.ToLowerInvariant()
        $Checksums += "$Hash  $($t.Name).zip"
        $Built += $t.Name
        Write-Host "OK: Built $OutZip (sha256: $Hash)"
    }

    if ($Built.Count -eq 0) {
        throw "No deliverable packages found in commit $CommitShort."
    }

    Set-Content -Path (Join-Path $ReleaseDir "SHA256SUMS.txt") -Value $Checksums -Encoding utf8
    Set-Content -Path (Join-Path $ReleaseDir ".build-commit") -Value @(
        "COMMIT=$CommitHash",
        "BUILT_AT=$((Get-Date).ToUniversalTime().ToString('yyyy-MM-ddTHH:mm:ssZ'))",
        "PACKAGES=$($Built -join ' ')"
    ) -Encoding utf8

    Write-Host "=== Release build complete for commit $CommitShort ==="
}
finally {
    Pop-Location
}
