<?php
// Build one self-contained browser script and an offline guide. The lab is never packaged.
if (PHP_SAPI!=='cli') exit;
chdir(__DIR__);
require_once 'core/package.php';
$version=\SlaedMove\toolVersion();
$dict=[];
foreach (['en','de','fr','pl','ru','uk'] as $lang) {
    $strings=json_decode(file_get_contents("lang/$lang.json"),true,16,JSON_THROW_ON_ERROR);
    if ($dict && array_keys($strings)!==array_keys($dict)) throw new Exception("Incomplete language: $lang");
    foreach ($strings as $key=>$value) {
        if (!is_string($value) || trim($value)==='') throw new Exception("$lang.$key");
        $dict[$key][$lang]=$value;
    }
}
$script="<?php\n// SLAED Migration Tool v$version | PHP 7.4+ on WordPress, 8.4+ on SLAED 8\nnamespace SlaedMove {\n";
$script.="use PDO, RuntimeException, DateTimeZone, DateTimeImmutable, Dom, Throwable, Route;\n";
$script.="function catalog(): array {\n    static \$strings = ".var_export($dict,true).";\n    return \$strings;\n}\n";
foreach (['core/package','core/helpers','core/import','core/content','adapters/wordpress','adapters/joomla','adapters/drupal','adapters/dle','core/hosting','adapters/bitrix','adapters/modx','adapters/typo3','adapters/evo','adapters/october','adapters/instant','templates/wizard'] as $unit) {
    $code=file_get_contents($unit.'.php');
    if (!preg_match('/^<\?php\s+namespace SlaedMove;/',$code)) throw new Exception($unit);
    if ($unit==='templates/wizard') $code=str_replace('/* FILE_IMPORT */',file_get_contents("templates/wxr.js")."\n".file_get_contents("templates/files.js"),$code);
    $script.="\n// $unit\n".preg_replace('/^<\?php\s+namespace SlaedMove;\s*/','',$code)."\n";
}
$script.="}\nnamespace {\n".substr(file_get_contents('core/entry.php'),5)."\n}\n";
token_get_all($script,TOKEN_PARSE);
$guide=str_replace('{{version}}',$version,file_get_contents('templates/guide.html'));
if (!is_dir('dist')) mkdir('dist');
// Honour a fixed build time when reproducing a previously tested archive.
$epoch=getenv('SOURCE_DATE_EPOCH');
if ($epoch!==false && (!ctype_digit($epoch) || (int)$epoch<315532800)) throw new Exception('Invalid SOURCE_DATE_EPOCH');
$zip=new ZipArchive();
if ($zip->open('dist/slaed-migration.zip',ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true) throw new Exception('ZIP');
foreach (['migrate.php'=>$script,'readme.html'=>$guide] as $path=>$data) {
    if (file_put_contents("dist/$path",$data)!==strlen($data) || !$zip->addFromString($path,$data)) throw new Exception($path);
    if ($epoch!==false && !$zip->setMtimeName($path,(int)$epoch)) throw new Exception('Archive timestamp');
}
if (!$zip->close()) throw new Exception('ZIP');
$filename='slaed-migration.zip';
$sha=hash_file('sha256','dist/'.$filename);
if (!$sha || !file_put_contents("dist/$filename.sha256","$sha  $filename\n")) throw new Exception('Checksum');
echo "Built $version\n";
