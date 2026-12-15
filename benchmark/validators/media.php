<?php
if(PHP_SAPI!=='cli')exit;
$base=dirname(__DIR__);
$files=glob("$base/runtime/media/manifest-*.json");
$expected=[];$actual=[];$bytes=0;$seen=0;
foreach($files as $f){
 $r=json_decode(file_get_contents($f),true,4,JSON_THROW_ON_ERROR);
 $expected+=$r['hashes'];$bytes+=$r['bytes'];
}
if(count($expected)!==10000)throw new Exception('Missing or repeated hashes');
for($i=1;$i<=10000;$i++){
 $file=sprintf('%s/runtime/media/%05d.jpg',$base,$i);
 $im=getimagesize($file);
 if(!$im||$im[2]!==IMAGETYPE_JPEG||$im[0]!==960||$im[1]!==768||$expected[hash_file('sha256',$file)]!==$i)throw new Exception("JPEG $i");
 $seen+=filesize($file);
}
if($seen!==$bytes||$seen<5*1024**3)throw new Exception('Bad size');
ksort($expected);
file_put_contents("$base/reports/media.json",json_encode(['files'=>10000,'unique'=>count($expected),'width'=>960,'height'=>768,'bytes'=>$bytes,'setSHA256'=>hash('sha256',implode('',array_keys($expected)))],JSON_PRETTY_PRINT));
echo "OK $bytes\n";