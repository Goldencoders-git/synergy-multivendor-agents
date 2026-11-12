$ErrorActionPreference = 'SilentlyContinue'
$root = 'D:\wamp64\www\wordpressProjects\wp-content\plugins\synergy-multivendor-agents'
$outDir = "$root\post-cleanup-audit-tmp"
$sha = [System.Security.Cryptography.SHA256]::Create()
# current non-node_modules inventory with hashes
$cur = @{}
foreach ($f in (Get-ChildItem $root -Recurse -File -Force | Where-Object { $_.FullName -notlike "$root\node_modules\*" })) {
    $rel = $f.FullName.Substring($root.Length+1)
    $h = [BitConverter]::ToString($sha.ComputeHash([IO.File]::ReadAllBytes($f.FullName))).Replace('-','').ToLower()
    $cur[$rel] = "$h`t$($f.Length)"
}
# prior manifest (pre-manual-deletion baseline from the cleanup mission)
$prior = @{}
foreach ($l in (Get-Content 'C:\Users\Synergy\Documents\sma-checkpoints\project-cleanup\post-cleanup-sha256.txt')) {
    $p = $l -split '  '
    if ($p.Count -ge 3) { $prior[$p[1]] = "$($p[0])`t$($p[2])" }
}
$deleted = $prior.Keys | Where-Object { -not $cur.ContainsKey($_) } | Sort-Object
$added   = $cur.Keys   | Where-Object { -not $prior.ContainsKey($_) } | Sort-Object
$changed = $prior.Keys | Where-Object { $cur.ContainsKey($_) -and ($cur[$_].Split("`t")[0]) -ne ($prior[$_].Split("`t")[0]) } | Sort-Object
$sb = New-Object System.Text.StringBuilder
[void]$sb.AppendLine("current non-nm files: $(@($cur).Count)   prior: $(@($prior).Count)")
[void]$sb.AppendLine("DELETED since cleanup-report ($(@($deleted).Count)):")
foreach ($d in $deleted) { [void]$sb.AppendLine("  $d  (was $($prior[$d].Split("`t")[1]) bytes, sha256 $($prior[$d].Split("`t")[0]))") }
[void]$sb.AppendLine("ADDED since cleanup-report ($(@($added).Count)):")
foreach ($a in $added) { [void]$sb.AppendLine("  $a  ($($cur[$a].Split("`t")[1]) bytes) sha256 $($cur[$a].Split("`t")[0])") }
[void]$sb.AppendLine("CHANGED since cleanup-report ($(@($changed).Count)):")
foreach ($c in $changed) { [void]$sb.AppendLine("  $c  prior-sha $($prior[$c].Split("`t")[0])  now-sha $($cur[$c].Split("`t")[0])") }
[IO.File]::WriteAllText((Join-Path $outDir 'manifest-diff.txt'), $sb.ToString(), [Text.UTF8Encoding]::new($false))
Write-Output "deleted=$(@($deleted).Count) added=$(@($added).Count) changed=$(@($changed).Count)"
Write-Output '--- current src/ files ---'
foreach ($k in ($cur.Keys | Where-Object { $_ -like 'src\*' } | Sort-Object)) { Write-Output ("  " + $k + "  " + ($cur[$k].Split("`t")[1]) + " bytes") }
Write-Output '--- zip/exe locations (outside node_modules) ---'
foreach ($k in ($cur.Keys | Where-Object { $_ -match '\.(zip|exe)$' })) { Write-Output ("  " + $k + "  " + ($cur[$k].Split("`t")[1]) + " bytes") }
Write-Output '--- current tests/ files ---'
foreach ($k in ($cur.Keys | Where-Object { $_ -like 'tests\*' } | Sort-Object)) { Write-Output ("  " + $k + "  " + ($cur[$k].Split("`t")[1]) + " bytes") }
