#!/usr/bin/env pwsh
<#
.SYNOPSIS
    Commerce Platform — Strict 5-Package Release ZIP Builder (Windows PowerShell)
.DESCRIPTION
    Builds ALL 5 independent WordPress installable ZIP packages strictly from a
    committed Git revision (single source of truth). Fails immediately if ANY
    of the 5 packages is missing or if component Header/Constant/readme.txt
    versions diverge:
      - release/commerce-base.zip
      - release/commerce-general.zip
      - release/commerce-fashion.zip
      - release/cozy-multi-language.zip
      - release/commerce-core.zip
#>

[CmdletBinding()]
param(
    [string]$Commit = ""
)

$ErrorActionPreference = "Stop"
$PlatformRelease = "v2.1.0"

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
        @{ Name = "commerce-base";       RepoPath = "themes/commerce-base";       HeaderFile = "themes/commerce-base/style.css";                 ConstFile = "themes/commerce-base/functions.php";                 ConstName = "CP_BASE_VERSION" },
        @{ Name = "commerce-general";    RepoPath = "themes/commerce-general";    HeaderFile = "themes/commerce-general/style.css";              ConstFile = "themes/commerce-general/functions.php";              ConstName = "CP_GENERAL_VERSION" },
        @{ Name = "commerce-fashion";    RepoPath = "themes/commerce-fashion";    HeaderFile = "themes/commerce-fashion/style.css";              ConstFile = "themes/commerce-fashion/functions.php";              ConstName = "CP_FASHION_VERSION" },
        @{ Name = "cozy-multi-language"; RepoPath = "plugins/cozy-multi-language"; HeaderFile = "plugins/cozy-multi-language/cozy-multi-language.php"; ConstFile = "plugins/cozy-multi-language/cozy-multi-language.php"; ConstName = "CINDYNOW_ML_VERSION" },
        @{ Name = "commerce-core";       RepoPath = "plugins/commerce-core";      HeaderFile = "plugins/commerce-core/commerce-core.php";        ConstFile = "plugins/commerce-core/commerce-core.php";        ConstName = "CP_CORE_VERSION" }
    )

    $Built = @()
    $Checksums = @()
    $VersionLines = @()

    foreach ($t in $Targets) {
        $Exists = git ls-tree -d $CommitHash $t.RepoPath
        if (-not $Exists) {
            Remove-Item -Recurse -Force $ReleaseDir -ErrorAction SilentlyContinue
            throw "Strict 5-package release mode failed — missing '$($t.RepoPath)' in commit $CommitShort."
        }

        $HeaderText = (git show "${CommitHash}:$($t.HeaderFile)") -join "`n"
        $ConstText  = (git show "${CommitHash}:$($t.ConstFile)") -join "`n"
        $ReadmeText = (git show "${CommitHash}:$($t.RepoPath)/readme.txt") -join "`n"

        $HeaderVer = if ($HeaderText -match '(?m)^[\s\*]*Version:\s*([^\r\n]+)') { $Matches[1].Trim() } else { "" }
        $ConstPattern = "define\(\s*'$($t.ConstName)'\s*,\s*'([^']+)'"
        $ConstVer  = if ($ConstText -match $ConstPattern) { $Matches[1].Trim() } else { "" }
        $ReadmeVer = if ($ReadmeText -match '(?m)^Stable tag:\s*([^\r\n]+)') { $Matches[1].Trim() } else { "" }

        if ([string]::IsNullOrWhiteSpace($HeaderVer) -or ($HeaderVer -ne $ConstVer) -or ($HeaderVer -ne $ReadmeVer)) {
            Remove-Item -Recurse -Force $ReleaseDir -ErrorAction SilentlyContinue
            throw "Version mismatch in $($t.Name) at commit $CommitShort (header='$HeaderVer', $($t.ConstName)='$ConstVer', readme='$ReadmeVer')."
        }

        $OutZip = Join-Path $ReleaseDir "$($t.Name).zip"
        git archive --format=zip --prefix="$($t.Name)/" -o $OutZip "${CommitHash}:$($t.RepoPath)"
        if (-not (Test-Path $OutZip) -or (Get-Item $OutZip).Length -le 0) {
            Remove-Item -Recurse -Force $ReleaseDir -ErrorAction SilentlyContinue
            throw "Built archive is missing or empty: $OutZip"
        }

        $Hash = (Get-FileHash -Path $OutZip -Algorithm SHA256).Hash.ToLowerInvariant()
        $SizeKB = [Math]::Round((Get-Item $OutZip).Length / 1KB, 1)
        $Checksums += "$Hash  $($t.Name).zip"
        $VersionLines += "$($t.Name)`t$HeaderVer`t$($t.Name).zip`t${SizeKB}K`t$Hash"
        $Built += $t.Name
        Write-Host "OK: Built $OutZip (v$HeaderVer, ${SizeKB}K, sha256: $Hash)"
    }

    if ($Built.Count -ne 5) {
        Remove-Item -Recurse -Force $ReleaseDir -ErrorAction SilentlyContinue
        throw "Expected exactly 5 release packages, built $($Built.Count)."
    }

    $BuiltAt = (Get-Date).ToUniversalTime().ToString('yyyy-MM-ddTHH:mm:ssZ')
    Set-Content -Path (Join-Path $ReleaseDir "SHA256SUMS.txt") -Value $Checksums -Encoding utf8
    Set-Content -Path (Join-Path $ReleaseDir "VERSIONS.txt") -Value (@(
        "PLATFORM_RELEASE=$PlatformRelease",
        "COMMIT=$CommitHash",
        "BUILT_AT=$BuiltAt",
        "PACKAGE_COUNT=$($Built.Count)",
        "",
        "# component`tversion`tarchive`tsize`tsha256"
    ) + $VersionLines) -Encoding utf8
    Set-Content -Path (Join-Path $ReleaseDir ".build-commit") -Value @(
        "PLATFORM_RELEASE=$PlatformRelease",
        "COMMIT=$CommitHash",
        "BUILT_AT=$BuiltAt",
        "PACKAGES=$($Built -join ' ')"
    ) -Encoding utf8

    Write-Host "=== Strict 5-package release build complete ($PlatformRelease @ $CommitShort) ==="
}
finally {
    Pop-Location
}
