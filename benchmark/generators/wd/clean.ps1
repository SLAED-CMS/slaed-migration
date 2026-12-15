param([Parameter(Mandatory)][ValidatePattern('^wd[a-f0-9]{10}$')][string]$Lab)
$ErrorActionPreference='Stop'
$bench=(Resolve-Path "$PSScriptRoot/../..").ProviderPath
$runtime=(Resolve-Path -LiteralPath "$bench/runtime").ProviderPath
$dir=(Resolve-Path -LiteralPath "$runtime/wd").ProviderPath
if($runtime -ne (Join-Path $bench 'runtime') -or $dir -ne (Join-Path $runtime 'wd')){throw 'Wrong lab location'}
if((Get-Item -LiteralPath $runtime).LinkType -or (Get-Item -LiteralPath $dir).LinkType){throw 'Expected ordinary directories'}
$cfg=Get-Content -LiteralPath "$dir/wd.json" -Raw | ConvertFrom-Json
if($cfg.id -cne $Lab){throw 'Wrong lab id'}
if(Get-ChildItem -LiteralPath $dir -Attributes ReparsePoint -Force -Recurse | Select-Object -First 1){throw 'Unexpected filesystem link'}
foreach($cms in @('wordpress','dle')){
    if(!(Test-Path -LiteralPath "$bench/reports/wd-$cms.json") -or !(Test-Path -LiteralPath "$bench/reports/wd-$cms-audit.json")){
        throw "Missing validation result for $cms"
    }
    & "$PSScriptRoot/stop.ps1" $cms
}
& php "$PSScriptRoot/setup.php" clean $Lab
if($LASTEXITCODE){throw 'Could not remove database'}
Remove-Item -LiteralPath $dir -Recurse -Force
