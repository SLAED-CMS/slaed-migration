param([Parameter(Mandatory)][ValidateSet("wordpress","dle")][string]$Cms)
$ErrorActionPreference='Stop'
$bench=(Resolve-Path "$PSScriptRoot/../..").ProviderPath
$dir="$bench/runtime/wd"
if($Cms -eq 'dle'){$root="$dir/dle/upload";$port=18921}else{$root="$dir/wp/public";$port=18920}
if(!(Test-Path -LiteralPath "$dir/wd.json")){throw 'Dedicated lab required'}
Copy-Item -LiteralPath "$bench/../dist/migrate.php" -Destination "$root/migrate.php"
$sessionDir="$dir/sessions-$port"
New-Item $sessionDir -ItemType Directory -Force|Out-Null
$options="-d session.save_path=`"$sessionDir`" -d memory_limit=128M -d max_execution_time=30 -d zend_extension=opcache -d opcache.cache_id=$Cms -d opcache.enable_cli=1 -d opcache.file_update_protection=0 -d opcache.validate_timestamps=0 -d display_errors=0 -S 127.0.0.1:$port -t `"$root`""
$proc=Start-Process -FilePath (Get-Command php).Source -ArgumentList $options -WindowStyle Hidden -PassThru -RedirectStandardError "$dir/$port.log"
if($proc.WaitForExit(1000)){throw "PHP server on port $port failed to start"}
$proc.Id | Set-Content "$dir/$port.pid"
