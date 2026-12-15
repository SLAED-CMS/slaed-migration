# Local test lab only. Uses previously downloaded release archives with pinned hashes.
$ErrorActionPreference='Stop'
$root=(Resolve-Path "$PSScriptRoot/../../runtime/jd").ProviderPath
$archives=@{
    'j.zip'='5f098c937311dc2efd3945f5b89d328def40897584bcc868738b6328538c2a3e'
    'j6.zip'='1866010a481cd5c089ab14c839849dcc345427343f0b372ad402a92a23ef6263'
    'dru.zip'='607641b734e58347d0752f562cfa2fe003c5138516cacf289589150da4c44013'
}
Push-Location $root
try {
    foreach ($a in $archives.Keys) {
        if ((Get-FileHash -LiteralPath $a -Algorithm SHA256).Hash -ne $archives[$a]) {throw "Archive mismatch $a"}
    }
    foreach ($item in 'site.json','joomla5','joomla6','drupal-11.3.0') {
        if (Test-Path -LiteralPath $item) {throw "Already present $item"}
    }
    php -r 'foreach(["j"=>"joomla5","j6"=>"joomla6","dru"=>"."] as $file=>$dir){$z=new ZipArchive();if($z->open("$file.zip")!==true||!$z->extractTo($dir))throw new RuntimeException("archive"); $z->close();}'
    if ($LASTEXITCODE) {throw 'Unpack'}
    php "$PSScriptRoot/db.php" create
    if ($LASTEXITCODE) {throw 'Database'}
    $c=Get-Content site.json -Raw|ConvertFrom-Json
    foreach ($j in 'joomla5','joomla6') {
        php "$j/installation/joomla.php" install --site-name=Lab --admin-user=Demo --admin-username=labadmin --admin-email=admin@example.org "--admin-password=$($c.pw)" --db-type=mysqli "--db-host=$($c.host)" "--db-user=$($c.id)" "--db-pass=$($c.pw)" "--db-name=$($c.id)_$j" --db-prefix=jd_ -n *> "$j-install.log"
        if ($LASTEXITCODE) {throw "Install $j"}
    }
    Set-Location drupal-11.3.0
    php core/scripts/drupal install standard "--password=$($c.pw)" --site-name=Lab -n *> ../drupal-install.log
    if ($LASTEXITCODE) {throw 'Install Drupal'}
    php "$PSScriptRoot/drupal-config.php"
    if ($LASTEXITCODE) {throw 'Drupal configuration'}
    Set-Location $root
    foreach ($s in 'joomla5','joomla6','drupal') {
        php "$PSScriptRoot/seed.php" $s link
        if ($LASTEXITCODE) {throw "Hardlink $s"}
    }
} finally {
    Pop-Location
}
