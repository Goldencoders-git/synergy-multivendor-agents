$ErrorActionPreference = 'Continue'
$root = 'D:\wamp64\www\wordpressProjects\wp-content\plugins\synergy-multivendor-agents'
$outDir = Join-Path $root 'post-cleanup-audit-tmp'
$suites = @(
    @{ id='UNIT';       file='tests\unit\run.php' },
    @{ id='REP-AUTH-1'; file='tests\unit\run-representative-ajax-security.php' },
    @{ id='REP-AUTH-2'; file='tests\unit\run-representative-verify-form-security.php' },
    @{ id='REP-WD-1';   file='tests\unit\run-representative-withdraw-security.php' },
    @{ id='STATIC';     file='tests\security-phase1-static.php' },
    @{ id='MODES';      file='tests\verify-phpunit-modes.php' },
    @{ id='PHPUNIT';    file='vendor\bin\phpunit' },
    @{ id='SELFTEST';   file='tests\integration-http\run.php --selftest' }
)
$php7 = 'D:\wamp64\bin\php\php7.4.33\php.exe'
foreach ($runtime in @(@{id='PHP82'; exe='php'}, @{id='PHP74'; exe=$php7})) {
    foreach ($s in $suites) {
        $log = Join-Path $outDir ("suite-{0}-{1}.log" -f $s.id, $runtime.id)
        "### runtime: $($runtime.exe)  suite: $($s.id)  cmd: php $($s.file)  date: $(Get-Date -Format o)" | Out-File $log -Encoding utf8
        $pieces = $s.file -split ' '
        $target = $pieces[0]
        $args2 = @(); if ($pieces.Count -gt 1) { $args2 = $pieces[1..($pieces.Count-1)] }
        & $runtime.exe $target @args2 *>> $log
        $exit = $LASTEXITCODE
        Add-Content $log "### EXIT CODE: $exit"
        "[$($runtime.id)][$($s.id)] exit=$exit" | Write-Output
    }
}
'Suite logs written:' | Write-Output
Get-ChildItem $outDir -Filter 'suite-*.log' | ForEach-Object { '{0}  {1} bytes' -f $_.Name, $_.Length }