param([ValidateSet("start","stop")][string]$Action='start',[string[]]$Sites=@('joomla5','joomla6','drupal'))
$ErrorActionPreference='Stop'
$root=(Resolve-Path "$PSScriptRoot/../../runtime/jd").ProviderPath
$php=(Get-Command php).Source
$ports=@{joomla5=18911;joomla6=18912;drupal=18913}
foreach($s in $Sites){
  if(!$ports.ContainsKey($s)){throw 'Invalid source'}
  $port=$ports[$s]
  $folder=if($s -eq 'drupal'){'drupal-11.3.0'}else{$s}
  if($Action -eq 'stop'){
    $num=[int](Get-Content -LiteralPath "$root/$s.pid" -Raw)
    $proc=Get-CimInstance Win32_Process -Filter "ProcessId=$num"
    if($proc -and $proc.Name -eq 'php.exe' -and $proc.CommandLine.Contains("127.0.0.1:$port ") -and $proc.CommandLine.Contains($root)) {Stop-Process -Id $num -Force}
    else {throw "Unverified process $s"}
    continue
  }
  if(!(Test-Path -LiteralPath "$root/$folder/index.php")){throw "Not installed $folder"}
  Copy-Item -LiteralPath "$PSScriptRoot/../../../dist/migrate.php" -Destination "$root/$folder/migrate.php"
  $params="-d zend_extension=opcache -d opcache.enable_cli=1 -d opcache.validate_timestamps=0 -d opcache.memory_consumption=256 -d memory_limit=128M -d max_execution_time=30 -d display_errors=0 -d auto_prepend_file=$PSScriptRoot/measure.php -d session.save_path=$root -S 127.0.0.1:$port -t $folder"
  $proc=Start-Process -FilePath $php -ArgumentList $params -WorkingDirectory $root -WindowStyle Hidden -PassThru -RedirectStandardError "$root/$s.log"
  $proc.Id|Set-Content "$root/$s.pid"
}