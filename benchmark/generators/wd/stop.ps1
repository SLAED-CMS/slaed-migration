param([ValidateSet("wordpress","dle")][string]$Cms)
$bench=(Resolve-Path "$PSScriptRoot/../..").ProviderPath
$dir="$bench/runtime/wd"
if($Cms -eq 'dle'){$port=18921}else{$port=18920}
$num=[int](Get-Content "$dir/$port.pid" -Raw)
$proc=Get-CimInstance Win32_Process -Filter "ProcessId=$num"
if($proc.Name -eq 'php.exe' -and $proc.CommandLine.Contains("127.0.0.1:$port ") -and $proc.CommandLine.Contains($dir)){Stop-Process -Id $num -Force}
