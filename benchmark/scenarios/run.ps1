param([Parameter(Mandatory)][string]$Cases,[Parameter(Mandatory)][int]$Port,[string]$Scenario='normal')
$ErrorActionPreference='Stop'
Set-Location -LiteralPath (Resolve-Path "$PSScriptRoot/../..")
. "$PSScriptRoot/server.ps1"
$failures=0
foreach($spec in $Cases.Split(',')){
 $name,$alias=$spec.Split('=')
 if(!$alias){$alias=$name}
 if($name -cnotmatch '^[a-z0-9]{1,16}$' -or $alias -cnotmatch '^[a-z0-9]{1,16}$'){throw 'name'}
 $dir="benchmark/runtime/target-$name"
 if(Test-Path "benchmark/reports/import-$name.json"){continue}
 $limit=(Get-Date).AddHours(3)
 while(!(Test-Path "benchmark/runtime/packages/$alias.slaed")){
    if((Get-Date) -gt $limit){throw "Missing $alias"}
    Start-Sleep -Seconds 10
 }
 $resume=Test-Path "$dir/port"
 if($resume -and [int](Get-Content "$dir/port") -ne $Port){throw "Port mismatch"}
 Start-BenchmarkTarget $name $Port (!$resume)
 $web=Get-Process -Id (Get-Content "$dir/php.pid")
 try{
  Start-Sleep -Seconds 1
  if($web.HasExited){throw "Port conflict"}
  node benchmark/scenarios/import.cjs $name $alias $Scenario *>> "$dir/run.log"
  if($LASTEXITCODE -ne 0){$failures++;Write-Output "FAIL $name"}else{Write-Output "OK $name"}
 }finally{if(!$web.HasExited){$web.Kill();$web.WaitForExit()}}
}
if($failures){exit 1}
