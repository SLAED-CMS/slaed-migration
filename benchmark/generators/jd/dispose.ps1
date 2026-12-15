# Explicitly remove only local lab credentials and databases after stopping the three servers.
$ErrorActionPreference='Stop'
$root=(Resolve-Path "$PSScriptRoot/../../runtime/jd").ProviderPath
foreach ($s in 'joomla5','joomla6','drupal') {
    $idFile=Join-Path $root "$s.pid"
    if (Test-Path -LiteralPath $idFile) {
        $num=[int](Get-Content -LiteralPath $idFile -Raw)
        $proc=Get-CimInstance Win32_Process -Filter "ProcessId=$num"
        if ($proc -and $proc.Name -eq 'php.exe' -and $proc.CommandLine.Contains($root)) {throw "Stop $s first"}
    }
}
php "$PSScriptRoot/db.php" dispose
if ($LASTEXITCODE) {throw 'Failed to remove Joomla lab databases'}
$files=@(
    'joomla5/configuration.php','joomla6/configuration.php',
    'drupal-11.3.0/sites/default/files/.sqlite','drupal-11.3.0/sites/default/files/.sqlite-wal',
    'drupal-11.3.0/sites/default/files/.sqlite-shm','drupal-11.3.0/sites/default/files/.ht.sqlite',
    'drupal-install.log','joomla5-install.log','joomla6-install.log'
)
foreach ($file in $files) {
    $target=Join-Path $root $file
    if (Test-Path -LiteralPath $target -PathType Leaf) {
        Remove-Item -LiteralPath $target -Force
    }
}
Get-ChildItem -LiteralPath $root -File -Filter 'sess_*' | ForEach-Object {
    Remove-Item -LiteralPath $_.FullName -Force
}
