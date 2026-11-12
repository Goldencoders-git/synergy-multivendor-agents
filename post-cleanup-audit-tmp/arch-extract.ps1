$ErrorActionPreference = 'SilentlyContinue'
$root = 'D:\wamp64\www\wordpressProjects\wp-content\plugins\synergy-multivendor-agents'
$outDir = "$root\post-cleanup-audit-tmp"
$files = Get-ChildItem "$root\src" -Recurse -Include *.php -File | Sort-Object Name
$files += Get-Item "$root\synergy-multivendor-agents.php"
$sb = New-Object System.Text.StringBuilder
foreach ($f in $files) {
    $rel = $f.FullName.Substring($root.Length+1)
    [void]$sb.AppendLine("##### FILE: $rel")
    # class & function declarations
    $lines = [IO.File]::ReadAllLines($f.FullName)
    for ($i=0; $i -lt $lines.Count; $i++) {
        $t = $lines[$i]
        if ($t -match '^\s*(abstract\s+)?class\s+(\w+)') { [void]$sb.AppendLine("  L$($i+1): DECL class $($Matches[2])") }
        if ($t -match '^\s*(public|private|protected)?\s*static\s+function\s+(\w+)') { [void]$sb.AppendLine("  L$($i+1): DECL static fn $($Matches[2])") }
        if ($t -match '^\s*function\s+(\w+)') {
            $m2 = $Matches[1]
            # skip nested functions (closures prefixed); only top-level members
            if ($lines[$i] -notmatch '\$\w+\s*=\s*function') {
                # only report when inside class context heuristically — just list all with indentation level
                if ($t -match '^\s{4}function\s+(\w+)|^\s{8}function\s+(\w+)') { [void]$sb.AppendLine("  L$($i+1): DECL fn $($Matches[1])$($Matches[2])") }
            }
        }
        if ($t -match "^\s*use\s+([\w\\]+);") { [void]$sb.AppendLine("  L$($i+1): USE  $($Matches[1])") }
        if ($t -match 'new\s+([\w\\\[\]()]+)\s*\(') { [void]$sb.AppendLine("  L$($i+1): NEW  $($Matches[1])") }
        if ($t -match '\b(add_action|add_filter|add_shortcode|add_menu_page|add_submenu_page|add_dashboard_page|register_rest_route|register_meta|register_post_type|register_taxonomy|add_role|add_cap|remove_cap|register_activation_hook|register_deactivation_hook|admin_post_\S+|wp_ajax_\S+|add_meta_box|add_settings_field|register_setting|add_shortcode|cron|wp_schedule_event|wp_schedule_single_event|do_action_)\s*\(') {
            [void]$sb.AppendLine("  L$($i+1): $($t.Trim().Substring(0,[Math]::Min(160,$t.Trim().Length)))")
        }
    }
    [void]$sb.AppendLine('')
}
foreach ($f in @('src\functions.php','src\RepresentativeRestController.php','src\RepresentativeProducts.php','src\RepresentativeList.php','src\RepresentativeVerifyList.php','src\RepresentativeWithdrawList.php')) {
    # these got skipped if above covers all — ensure
}
[IO.File]::WriteAllText((Join-Path $outDir 'php-architecture-extract.txt'), $sb.ToString(), [Text.UTF8Encoding]::new($false))
Write-Output "extract written: $((Get-Item (Join-Path $outDir 'php-architecture-extract.txt')).Length) bytes"

# include/include target existence check
$incTargets = @()
foreach ($f in (Get-ChildItem "$root\src" -Recurse -Include *.php -File)) {
    Select-String -LiteralPath $f.FullName -Pattern "include(_once)?\s*\(\s*(.+)|include\s+(\S+)|require(_once)?\s+(.+)" | ForEach-Object {
        $line = $_.Line
        $m = [regex]::Match($line, '(?<q>["''])(?<path>[^"'']+)\1')
        if ($m.Success) { $incTargets += [pscustomobject]@{ file=$f.FullName.Substring($root.Length+1); line=$_.LineNumber; raw=$m.Groups['path'].Value } }
    }
}
$xs = New-Object System.Text.StringBuilder
foreach ($t in $incTargets) {
    $raw = $t.raw
    $resolved = $raw -replace '\', '/'
    # get_constant substitution guesses
    $guess = $raw
    foreach ($c in @('SYNERGY_REPRESENTATIVE_INCLUDES','SYNERGY_REPRESENTATIVE_VIEWS')) {
        $guess = $guess -replace $c, ''
    }
    $guess = $guess -replace '\$root\s*\.\s*',''
    # strip quote characters and commas
    foreach ($ch in @('"',"'",',','.')) { $guess = $guess.Replace($ch, '') }
    $guess = $guess.Trim(' ').Trim('(', ' ').Trim(')')
    $candidate = ($guess -replace '^/+','') -replace 'views', 'templates' -replace '\\','/'
    $full1 = Join-Path $root ($candidate.TrimStart('/'))
    $full2 = $full1 -replace 'src/',''
    $exists = (Test-Path $full1) -or (Test-Path $full2)
    [void]$xs.AppendLine("[$(if($exists){'EXISTS'}else{'CHECK'})] $($t.file):$($t.line) raw=[$raw] guess=[$candidate]")
}
[IO.File]::WriteAllText((Join-Path $outDir 'include-targets.txt'), $xs.ToString(), [Text.UTF8Encoding]::new($false))
Write-Output "inc targets: $(@($incTargets).Count)"
