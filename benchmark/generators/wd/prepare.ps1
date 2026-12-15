param(
    [Parameter(Mandatory)][string]$WordPressTree,
    [Parameter(Mandatory)][string]$DleZip,
    [switch]$AcceptedDemoAgreement
)
# Local Windows benchmark helper only. Never distribute CMS code or this lab with migrate.php.
$ErrorActionPreference='Stop'
if(!$AcceptedDemoAgreement){throw 'Use only after accepting the DLE 21 demo agreement for this test.'}
$bench=(Resolve-Path "$PSScriptRoot/../..").ProviderPath
$dir="$bench/runtime/wd"
$wp=(Resolve-Path -LiteralPath $WordPressTree).ProviderPath
$zip=(Resolve-Path -LiteralPath $DleZip).ProviderPath
if(!(Test-Path -LiteralPath "$wp/wp-includes/version.php")){throw 'WordPress tree missing'}
if(Test-Path -LiteralPath $dir){throw 'Use a fresh benchmark/runtime/wd directory'}
foreach($port in @(18920,18921)){
    if(Get-NetTCPConnection -LocalPort $port -State Listen -ErrorAction SilentlyContinue){throw "Port $port is busy"}
}
New-Item -ItemType Directory -Path "$dir/wp/public","$dir/dle" | Out-Null
& robocopy $wp "$dir/wp/public" /E /XJ /XD uploads cache /XF migrate.php baseline.php wp-config.php /R:0 /W:0 /NFL /NDL /NJH /NJS /NP
if($LASTEXITCODE -ge 8){throw 'WordPress copy failed'}
Expand-Archive -LiteralPath $zip -DestinationPath "$dir/dle"
if(!(Test-Path -LiteralPath "$dir/dle/upload/install.php")){throw 'DLE demo files missing'}
& php "$PSScriptRoot/setup.php" create
if($LASTEXITCODE){throw 'Temporary database setup failed'}
& php "$PSScriptRoot/setup.php" wordpress
if($LASTEXITCODE){throw 'WordPress installation failed'}
& "$PSScriptRoot/server.ps1" dle
& node "$PSScriptRoot/install.cjs" --demo-agreement-already-accepted
if($LASTEXITCODE){throw 'DLE installation failed'}
foreach($cms in @('wordpress','dle')){
    & php "$PSScriptRoot/seed.php" $cms
    if($LASTEXITCODE){throw "Failed to fill $cms"}
}
& php "$PSScriptRoot/media.php"
if($LASTEXITCODE){throw 'Media links failed'}
& "$PSScriptRoot/server.ps1" wordpress
