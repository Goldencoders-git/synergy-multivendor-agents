$ErrorActionPreference = 'SilentlyContinue'
$root = 'D:\wamp64\www\wordpressProjects\wp-content\plugins\synergy-multivendor-agents'
$outDir = "$root\post-cleanup-audit-tmp"
# 1. group deletions by top-level and second-level segment
$diff = Get-Content (Join-Path $outDir 'manifest-diff.txt')
$subset = 'DELETED'
$deleted = @(); $inSection = $false
foreach ($l in $diff) {
    if ($l -like 'DELETED*') { $inSection = $true; continue }
    if ($l -match '^  (\S.*?[^)\s  ])\s+\(was ') { if ($inSection) { $deleted += $Matches[1] }; continue } else { $inSection = $false }
}
# simpler: re-derive from prior manifest vs current cur from inv-diff (already have lists in file lines above attach '  ')
# fallback: use existing file with lines starting '  '
$deleted = $diff | Where-Object { $_ -match '^  (.+?) \(was ' } | ForEach-Object { $Matches[1] }
$sb = New-Object System.Text.StringBuilder
$groups = $deleted | Group-Object { ($_).Split('\')[0..1] -join '\' }
foreach ($g in ($groups | Sort-Object Name)) {
    $sz = 0.0
    foreach ($l in ($g.Group)) { if ($l -match 'was (\d+) bytes') { $sz += [double]$Matches[1] } }
    [void]$sb.AppendLine("| deleted: $($g.Name) | $($g.Count) files | $([math]::Round($sz/1MB,2)) MB |")
}
[IO.File]::WriteAllText((Join-Path $outDir 'deletions-grouped.txt'), $sb.ToString(), [Text.UTF8Encoding]::new($false))
Write-Output ($sb.ToString())

# 2. cross-reference scan: remaining sources reference deleted trees?
Write-Output '--- references from remaining PHP to deleted symbols ---'
$srcFiles = Get-ChildItem "$root\src" -Recurse -Include *.php -File
$patterns = @(
  @{name='Market\ (namespace)';   rx='SMA\\Market|Market\\'},
  @{name='Management\ (ns)';     rx='SMA\\Management|Management\\'},
  @{name='Invoice\ (ns)';        rx='SMA\\Invoice|Invoice\\'},
  @{name='Freelance\ (ns)';      rx='SMA\\Freelance|Freelance\\'},
  @{name='Support\ (ns)';        rx='SMA\\Support|Support\\'},
  @{name='Tests\ (ns)';          rx='SMA\\Tests'},
  @{name='Market classes bare';  rx='CacheInvalidate|ObjectCache|TransientCache|AjaxResponseError|RESTResponseError|SynergyException|Singleton|ChainableContainer'}
)
foreach ($f in $srcFiles) {
    $rel = $f.FullName.Substring($root.Length+1)
    foreach ($p in $patterns) {
        $hits = Select-String -LiteralPath $f.FullName -Pattern $p.rx -AllMatches
        if ($hits) {
            Write-Output ("  [$($p.name)] $rel ain lines: " + ((($hits | ForEach-Object { $_.Line }) | Select-Object -First 3) -join '  ||  '))
        }
    }
}
# 3. require/include scanning
Write-Output '--- require/include lines in remaining PHP ---'
foreach ($f in $srcFiles) {
    $rel = $f.FullName.Substring($root.Length+1)
    Select-String -LiteralPath $f.FullName -Pattern '^\s*require(_once)?\s|^\s*include(_once)?\s|include\(|require\(' | ForEach-Object {
        Write-Output ("  $rel`:$($_.LineNumber): $($_.Line.Trim().Substring(0,[Math]::Min(120,$_.Line.Trim().Length)))")
    }
}
# 4. added files
Write-Output '--- ADDED list ---'
$ad = $diff | Where-Object { $_ -match '^  (.+?) \(' -and $_ -notmatch 'was ' } | ForEach-Object { ($Matches[1]) }
foreach ($l in ($diff | Select-String -Pattern '^  .*\(.*\)' | Where-Object { $_.Line -notmatch 'was ' })) { Write-Output ("  " + $l.Line) }
