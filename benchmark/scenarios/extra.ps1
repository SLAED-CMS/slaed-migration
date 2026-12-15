param([ValidatePattern('^[a-z0-9]{0,6}$')][string]$Suffix='')
$ErrorActionPreference='Stop'
Set-Location -LiteralPath (Resolve-Path "$PSScriptRoot/../..")
. "$PSScriptRoot/server.ps1"
$port=18936
foreach($test in 'browser','faults','existing'){
 $name=$test+$Suffix
 $port++
 $dir="benchmark/runtime/target-$name"
 Start-BenchmarkTarget $name $port
 $web=Get-Process -Id (Get-Content "$dir/php.pid")
 try{
  Start-Sleep -Seconds 1
  if($web.HasExited){throw "Port conflict"}
  node benchmark/scenarios/$test.cjs $name
  if($LASTEXITCODE -ne 0){throw "FAIL $name"}
  if($test -eq 'browser'){
   php benchmark/validators/recovery.php $name
   if($LASTEXITCODE -ne 0){throw "Recovery"}
  }
 }finally{if(!$web.HasExited){$web.Kill();$web.WaitForExit()}}
 php benchmark/scenarios/site.php $name drop
 if($LASTEXITCODE -ne 0){throw "Database cleanup failed"}
}