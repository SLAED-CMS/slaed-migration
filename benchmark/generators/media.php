<?php
// Benchmark data. Genuine encoded JPEGs, no padding, holes or duplicate payloads.
if (PHP_SAPI!=='cli') exit;
$dir=dirname(__DIR__).'/runtime/media';
if(!is_dir($dir))mkdir($dir,0700,true);
$w=960;$h=768;$n=$w*$h*3;
$bmp=pack('a2VvvVVVVvvVVVVVV','BM',$n+54,0,0,54,40,$w,$h,1,24,0,$n,0,0,0,0);
$shard=(int)($argv[1]??1);$step=(int)($argv[2]??1);
if($shard<1||$step<$shard)exit(1);
$hashes=[];$bytes=0;
for($i=$shard;$i<=10000;$i+=$step) {
    $file=sprintf('%s/%05d.jpg',$dir,$i);
    if(!is_file($file)){
        $image=imagecreatefromstring($bmp.random_bytes($n));
        if(!imagejpeg($image,$file.'.part',84)||!rename($file.'.part',$file))throw new Exception('JPEG');
        unset($image);
    }
    $size=filesize($file);
    if($size<536871 || getimagesize($file)[2]!==IMAGETYPE_JPEG)throw new Exception('Size');
    $hashes[hash_file('sha256',$file)]=$i;
    $bytes+=$size;
}
file_put_contents($dir."/manifest-$shard.json",json_encode(['bytes'=>$bytes,'hashes'=>$hashes],JSON_THROW_ON_ERROR));
echo count($hashes)," JPEGs, $bytes bytes\n";