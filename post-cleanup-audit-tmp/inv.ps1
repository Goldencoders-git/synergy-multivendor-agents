$ErrorActionPreference = 'SilentlyContinue'
$root = 'D:\wamp64\www\wordpressProjects\wp-content\plugins\synergy-multivendor-agents'
$outDir = "$root\post-cleanup-audit-tmp"
$allFiles = Get-ChildItem $root -Recurse -File -Force
$total = $allFiles | Measure-Object Length -Sum
# top-level rollup
$rollup = @()
foreach ($g in ($allFiles | Group-Object { $_.FullName.Substring($root.Length+1).Split('\')[0] })) {
    $s = ($g.Group | Measure-Object Length -Sum).Sum
    $rollup += [pscustomobject]@{ seg = $g.Name; files = $g.Count; MB = [math]::Round($s/1MB,2) }
}
$rollup = $rollup | Sort-Object MB -Descending
# second-level rollups for the 4 key dirs
$deep = @()
foreach ($top in @('assets','build','cypress','src','tests','templates','docs','languages')) {
    $d = Join-Path $root $top
    if (Test-Path $d) {
        $files = Get-ChildItem $d -Recurse -File -Force
        if (-not $files) { $deep += [pscustomobject]@{ dir=$top; sub='(ROOT-LEVEL ONLY)'; files=0; MB=0; note='dir exists, EMPTY or files only at that level' }
            $files = Get-ChildItem $d -File -Force 
        }
        foreach ($g in ($files | Group-Object { $n=$_.FullName.Substring((Join-Path $root $top).Length+1); if ($n -match '^[^\\]+\\') { $n.Split('\')[0] } else { '(top-level files)' } })) {
            $s = ($g.Group | Measure-Object Length -Sum).Sum
            $deep += [pscustomobject]@{ dir=$top; sub=$g.Name; files=$g.Count; MB=[math]::Round($s/1MB,2); note='' }
        }
    } else {
        $deep += [pscustomobject]@{ dir=$top; sub='ABSENT'; files=0; MB=0; note='directory gone' }
    }
}
# extension stats for remaining trees
$exts = foreach ($g in ($allFiles | Group-Object { ($_ | ForEach-Object { $_.Extension.ToLower() }) })) { }
$extStats = @()
foreach ($g in ($allFiles | Group-Object Extension)) {
    $s = ($g.Group | Measure-Object Length -Sum).Sum
    $extStats += [pscustomobject]@{ ext=if($g.Name){$g.Name.ToLower()}else{'(none)'}; files=$g.Count; MB=[math]::Round($s/1MB,2) }
}
$extStats = $extStats | Sort-Object MB -Descending | Select-Object -First 20
$json = [ordered]@{
    root=$root; generatedAt=(Get-Date -Format o)
    totals=[ordered]@{ files=$allFiles.Count; bytes=$total.Sum; MB=[math]::Round($total.Sum/1MB,2) }
    topRollup=$rollup; keyDirRollup=$deep; extStats=$extStats
}
$json | ConvertTo-Json -Depth 6 | Set-Content (Join-Path $outDir 'audit-inventory.json') -Encoding UTF8
$sb = New-Object System.Text.StringBuilder
[void]$sb.AppendLine("TOTAL files: $($allFiles.Count)  total: $([math]::Round($total.Sum/1MB,2)) MB")
[void]$sb.AppendLine('--- top-level rollup ---')
foreach ($r in $rollup) { [void]$sb.AppendLine("| $($r.seg) | $($r.files) | $($r.MB) MB |") }
[void]$sb.AppendLine('--- key dir second-level rollup ---')
foreach ($r in $deep) { [void]$sb.AppendLine("| $($r.dir)/$($r.sub) | $($r.files) | $($r.MB) MB | $($r.note)") }
[void]$sb.AppendLine('--- extensions ---')
foreach ($r in $extStats) { [void]$sb.AppendLine("| $($r.ext) | $($r.files) | $($r.MB) MB |") }
[void]$sb.AppendLine('--- assets/ full listing ---')
Get-ChildItem (Join-Path $root 'assets') -Recurse -Force | ForEach-Object { $rel=$_.FullName.Substring($root.Length+1); if($_.PSIsContainer){[void]$sb.AppendLine("[DIR] $rel")}else{[void]$sb.AppendLine("$rel ($($_.Length) bytes)")} }
[void]$sb.AppendLine('--- build/ full listing ---')
Get-ChildItem (Join-Path $root 'build') -Recurse -Force | ForEach-Object { $rel=$_.FullName.Substring($root.Length+1); if($_.PSIsContainer){[void]$sb.AppendLine("[DIR] $rel")}else{[void]$sb.AppendLine("$rel ($($_.Length) bytes)")} }
[void]$sb.AppendLine('--- cypress/ full listing ---')
Get-ChildItem (Join-Path $root 'cypress') -Recurse -Force | ForEach-Object { $rel=$_.FullName.Substring($root.Length+1); if($_.PSIsContainer){[void]$sb.AppendLine("[DIR] $rel")}else{[void]$sb.AppendLine("$rel ($($_.Length) bytes)")} }
[IO.File]::WriteAllText((Join-Path $outDir 'audit-inventory.txt'), $sb.ToString(), [Text.UTF8Encoding]::new($false))
Write-Output $sb.ToString()