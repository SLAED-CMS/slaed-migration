function Start-BenchmarkTarget([string]$name,[int]$port,[bool]$init=$true){
$root=(Get-Location).Path+"\benchmark\runtime\target-$name"
if($init){php benchmark/scenarios/site.php $name init $port;if($LASTEXITCODE -ne 0){throw 'init'}}
$php=(Get-Command php).Source
$proc=Start-Process -FilePath $php -ArgumentList "-d zend_extension=opcache -d opcache.enable_cli=1 -d opcache.cache_id=bench$name -d opcache.file_update_protection=0 -d opcache.memory_consumption=64 -d opcache.interned_strings_buffer=8 -d opcache.validate_timestamps=0 -d session.gc_maxlifetime=21600 -d `"session.save_path=$root/sessions`" -d memory_limit=128M -d max_execution_time=30 -S 127.0.0.1:$port -t `"$root/public`" benchmark/scenarios/router.php" -WindowStyle Hidden -PassThru -RedirectStandardError "$root/http.log"
$proc.Id|Set-Content "$root/php.pid"
}
