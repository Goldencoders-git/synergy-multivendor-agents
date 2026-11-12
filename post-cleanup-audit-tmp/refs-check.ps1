$ErrorActionPreference = 'SilentlyContinue'
$root = 'D:\wamp64\www\wordpressProjects\wp-content\plugins\synergy-multivendor-agents'
$outDir = "$root\post-cleanup-audit-tmp"

Write-Output '=== 1. template include-target existence ==='
$targets = @(
  'templates\admin\dashboard-grid.php','templates\admin\withdraw-edit.php','templates\admin\withdraw-new.php',
  'templates\admin\representatitve-list.php','templates\admin\representatitve-verify-list.php','templates\admin\representative-data.php',
  'templates\admin\withdraw-list.php','templates\admin\product_settings.php','templates\admin\test.php',
  'templates\account\became-a-representative-section.php','templates\admin\representative_admin_verify_actions.php',
  'templates\page-app.php'
)
foreach ($t in $targets) {
    if (Test-Path (Join-Path $root $t)) { Write-Output "EXISTS  $t" } else { Write-Output "MISSING $t  (include from src, execution path: admin page/ajax render)" }
}
Write-Output ''
Write-Output '=== 2. ALL actual template files ==='
Get-ChildItem "$root\templates" -Recurse -File | ForEach-Object { Write-Output $_.FullName.Substring($root.Length+1) }
Write-Output ''
Write-Output '=== 3. references to parent-plugin / deleted helper symbols in remaining code ==='
$src = Get-ChildItem "$root\src","$root\templates" -Recurse -Include *.php -File
$patterns = @('synergy_get_option','synergy\(\)','synergy_activated','Marketplace','Market\\Helper','Market\\Cache','SYNERGY_REPRESENTATIVE_ASSETS','integration with dokan|dokan_','synergy_is_seller_has_order','Tarikh')
foreach ($p in $patterns) {
    $hits = Select-String -Path $src.FullName -Pattern $p -AllMatches
    Write-Output "--- [$p] files-with-hits: $(@(($hits | Select-Object -Unique Path).Count))"
    $hits | Select-Object -First 6 | ForEach-Object { Write-Output ("   " + $_.Path.Substring($root.Length+1) + ":" + $_.LineNumber + ": " + $_.Line.Trim().Substring(0,[Math]::Min(110,$_.Line.Trim().Length))) }
}
Write-Output ''
Write-Output '=== 4. deleted-bytes exact (from prior manifest) ==='
$sum = 0.0; $n = 0
$d = Get-Content (Join-Path $outDir 'manifest-diff.txt') | Where-Object { $_ -match '^  (.+?) \(was (\d+) bytes' }
foreach ($m in $d) { if ($m -match 'was (\d+) bytes') { $sum += [double]$Matches[1]; $n++ } }
Write-Output "deleted files: $n, bytes total: $sum ($([math]::Round($sum/1MB,2)) MB)"
Write-Output ''
Write-Output '=== 5. RepresentativeRestController references ==='
foreach ($k in (Get-ChildItem "$root\src","$root\tests" -Recurse -Include *.php -File)) {
    $hits = Select-String -LiteralPath $k.FullName -Pattern 'RepresentativeRestController|Represetative::|new Represetative|Represetative\(' -AllMatches
    if ($hits) { Write-Output ("  " + $k.FullName.Substring($root.Length+1) + " lines " + (($hits | ForEach-Object { $_.LineNumber }) -join ',') + ": " + (($hits | ForEach-Object { $_.Line.Trim() } | Select-Object -Unique) -join ' || ')) }
}
