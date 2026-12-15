param([ValidateSet("bitrix","instant")]$Cms,[ValidateSet("install","export","stop")]$Action)
$ErrorActionPreference='Stop'
$root=(Resolve-Path "$PSScriptRoot/../../runtime/bi").Path
$port=if($Cms -eq "instant"){18919}else{18918}
$server="$root/$Cms.pid"
if($Action -eq "stop"){
    if(Test-Path $server){
        $proc=Get-Process -Id (Get-Content $server) -ErrorAction SilentlyContinue
        if($proc -and $proc.ProcessName -eq "php" -and $proc.CommandLine.Contains("127.0.0.1:$port")){
            $report="$PSScriptRoot/../../reports/bi-$Cms.json"
            if((Test-Path -LiteralPath $report) -and $proc.CommandLine.Contains('memory_limit=128M')){
                $data=Get-Content -Raw -LiteralPath $report | ConvertFrom-Json
                $data | Add-Member -NotePropertyName windows_worker_peak_working_set_bytes -NotePropertyValue $proc.PeakWorkingSet64 -Force
                $data | ConvertTo-Json -Depth 6 | Set-Content -LiteralPath $report -Encoding utf8NoBOM
            }
            Stop-Process -Id $proc.Id
        }
        Remove-Item -LiteralPath $server
    }
    exit
}
if(Test-Path $server){throw "Already running"}
$dir="$root/real$Cms"
$mem="512M"
$time=180
if($Action -eq "export"){
    if(!(Test-Path "$dir/index.php")){throw "Not installed"}
    Copy-Item -LiteralPath "$PSScriptRoot/../../../dist/migrate.php" -Destination "$dir/migrate.php"
    $mem="128M"
    $time=30
}
$options="-d short_open_tag=1 -d opcache.enable_cli=1 -d opcache.validate_timestamps=0 -d session.save_path=$root/sessions -d memory_limit=$mem -d max_execution_time=$time -d display_errors=0 -d log_errors=1 -S 127.0.0.1:$port -t $dir"
$proc=Start-Process -WindowStyle Hidden -FilePath (Get-Command php).Source -ArgumentList $options -PassThru -RedirectStandardError "$root/$Cms-$Action.log"
$proc.Id | Set-Content -LiteralPath $server
Write-Output "$Cms $Action server PID $($proc.Id)"