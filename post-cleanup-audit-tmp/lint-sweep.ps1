$ErrorActionPreference = 'Continue'
$root = 'D:\wamp64\www\wordpressProjects\wp-content\plugins\synergy-multivendor-agents'
$outDir = Join-Path $root 'post-cleanup-audit-tmp'
$php7 = 'D:\wamp64\bin\php\php7.4.33\php.exe'
$targets = @()
$targets += Get-ChildItem "$root\src" -Recurse -Include *.php -File
$targets += Get-Item "$root\synergy-multivendor-agents.php"
$targets += (Get-ChildItem "$root\templates" -Recurse -Include *.php -File)
$targets += (Get-ChildItem "$root\tests" -Recurse -Include *.php -File)
$roots = @('composer.json','composer.lock') | Where-Object { Test-Path (Join-Path $root $_) }
foreach ($runtime in @(@{id='PHP82'; exe='php'}, @{id='PHP74'; exe=$php7})) {
    $log = Join-Path $outDir ("php-lint-sweep-{0}.log" -f $runtime.id)
    $ok = 0; $fail = 0; $failList = @()
    foreach ($f in ($targets | Sort-Object FullName -Unique)) {
        $null = & $runtime.exe -l $f.FullName 2>&1
        if ($LASTEXITCODE -eq 0) { $ok++ } else { $fail++; $failList += $f.FullName.Substring($root.Length+1) }
    }
    $report = "runtime=$($runtime.id)  files=$($targets.Count)  lint-ok=$ok  lint-fail=$fail"
    foreach ($x in $failList) { $report += "`n  SYNTAX-FAIL: $x" }
    $report | Out-File $log -Encoding utf8
    $report | Write-Output
}
