<?php
// Run with php tests/release.php after building the release.
if (PHP_SAPI!=='cli') exit;
chdir(dirname(__DIR__));
function verify(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException($label);
}
$checksum=hash_file('sha256','dist/slaed-migration.zip').'  slaed-migration.zip';
verify(trim(file_get_contents('dist/slaed-migration.zip.sha256'))===$checksum,'Release checksum');
$archive=new ZipArchive();
verify($archive->open('dist/slaed-migration.zip')===true && $archive->numFiles===2,'Release members');
foreach (['migrate.php','readme.html'] as $name) {
    $data=file_get_contents("dist/$name");
    verify($archive->getFromName($name)===$data,$name);
    verify(!preg_match('~(?:127\.0\.0\.1|\.loc[/\'"]|[a-z]:[\\\\/]OSPanel|\.lab/|accounts\.tsv|{{version}})~i',$data),'Local dependency in '.$name);
    verify(strpos($data,'Released under the MIT License.')!==false,'Missing license');
}
$archive->close();
$code=file_get_contents('dist/migrate.php');
token_get_all($code,TOKEN_PARSE);
$guide=file_get_contents('dist/readme.html');
verify(substr_count($guide, '<code>CREATE</code>')===6 && substr_count($guide, '<code>DROP</code>')===6,'Staging permissions');
// The browser receives a subset of the dictionary. A missing key must fail before release.
$helpers=file_get_contents('core/helpers.php');
verify(preg_match('~function browserTexts\(\).*?foreach \(\[(.*?)\] as \$key\)~s',$helpers,$subset)===1,'Browser dictionary');
preg_match_all("~'([a-zA-Z0-9_]+)'~",$subset[1],$exposed);
preg_match_all("~(?:\\bL\\.|\\bfmt\\(')([a-zA-Z0-9_]+)~",$code,$uses);
foreach (array_unique($uses[1]) as $key) verify(in_array($key,$exposed[1],true),'Missing browser message '.$key);
foreach (['en','de','fr','pl','ru','uk'] as $lang) {
    $map=json_decode(file_get_contents("lang/$lang.json"),true,16,JSON_THROW_ON_ERROR);
    foreach ($exposed[1] as $key) verify(isset($map[$key]),'Missing translation '.$lang.'.'.$key);
    verify(preg_match('~<section id="'.$lang.'"[^>]*>(.*?)</section>~s',$guide,$m)===1,$lang);
    verify(substr_count($m[1],'<h2>')===5 && strpos($m[1],'.slaed')!==false && strpos($m[1],'.wp2sl')!==false,'Guide '.$lang);
    foreach (['download','check','begin','resume','clear','other'] as $key) verify(strpos($m[1],$map[$key])!==false,"Guide $lang.$key");
    verify(strpos($map['export'],'%CMS%')!==false,'Missing source name in export heading');
    foreach ($map as $key=>$value) {
        preg_match_all('~\{\d+\}~',$value,$matches);
        $args=$matches[0];sort($args);
        if ($lang==='en') $ref[$key]=$args;
        verify($ref[$key]===$args,"Placeholders $lang.$key");
    }
}
foreach (['wordpress','joomla','drupal','dle','bitrix','modx','typo3','evo','october','instant'] as $cms) {
    verify(strpos($code,'function '.$cms.'Batch(')!==false && isset($map[$cms.'Scope']),$cms);
}
foreach (['tilda','wix','wixrss','ucoz','wxr','squarespace'] as $name) {
    verify(strpos($code,'value="'.$name.'"')!==false && isset($map[$name.'Hint']),'Missing file import '.$name);
    foreach (['en','de','fr','pl','ru','uk'] as $lang) {
        $text=json_decode(file_get_contents("lang/$lang.json"),true,16,JSON_THROW_ON_ERROR);
        verify(strpos($guide,$text[$name.'Hint'])!==false,'Missing instructions '.$lang.' '.$name);
    }
}
verify(strpos($code,file_get_contents('templates/files.js'))!==false,'Embedded file reader');
verify(strpos($code,file_get_contents('templates/wxr.js'))!==false,'Embedded WXR reader');
echo "OK. Two exact members, six guides, ".count($ref)." messages per language, ten CMS adapters and six file imports.\n";
