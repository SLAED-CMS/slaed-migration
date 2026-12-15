<?php
require __DIR__.'/db.php';
if($action!=='verify')exit(2);
$dest=$bench.'/runtime/packages/'.$cms.'.slaed';
$partial=$dir.'/'.$cms.'.part';
$report=json_decode(file_get_contents("$dir/$cms.export.json"),true,32,JSON_THROW_ON_ERROR);
function check(bool $valid,string $reason):void{ if(!$valid)throw new RuntimeException($reason); }
check(!file_exists($dest)&&is_file($partial)&&$report['package_bytes']===filesize($partial),'package path');
$typo=$cms==='typo3';
$counts=['start'=>0,'user'=>0,'cat'=>0,'post'=>0,'photo'=>0];
$expected=['start'=>1,'user'=>$typo?5000:0,'cat'=>$typo?0:500,'post'=>$typo?51000:50000,'photo'=>10000];
$hashes=[];$expectedBytes=0;
foreach(glob($bench.'/runtime/media/manifest-*.json') as $manifest){
 $data=json_decode(file_get_contents($manifest),true,32,JSON_THROW_ON_ERROR);
 $hashes+=$data['hashes'];
 $expectedBytes+=$data['bytes'];
}
check(count($hashes)===10000&&$expectedBytes>=5*1024**3,'media manifests');
$total=$bytes=0;$hash=str_repeat('0',64);$complete=false;
$fh=fopen($partial,'rb');
while(($line=fgets($fh,16777217))!==false){
 [$kind,$id,$item]=json_decode($line,true,32,JSON_THROW_ON_ERROR);
 if($kind==='end'){
  check($total===$id&&$hash===$item&&fgetc($fh)===false,'chain');
  $complete=true;break;
 }
 ++$total;$hash=hash('sha256',$hash.$line);
 check(isset($counts[$kind])&&$item['id']===$id&&!str_contains($line,'NEVER_EXPORT'),"private data or bad record $total");
 ++$counts[$kind];
 check($kind==='photo'||$id===$counts[$kind],"$kind gap $id");
 if($kind==='start')check($total===1&&$item['source']===$cms&&$item['excluded']===3&&$item['format']==='SLAED-MIGRATION-1','manifest');
 if($kind==='user')check($item['login']==="typo3_$id"&&$item['email']==="typo3_$id@example.org",'profile');
 if($kind==='cat')check($item['parent']===($id>100?$id%100+1:0),'parent');
 if($kind==='post'){
  check(str_contains($item['body'],"Public material #$id.")&&str_contains($item['body'],'Łódź, Київ.'),'body');
  if($typo)check($item['type']==='page'&&$item['parent']===($id===1?0:($id<=1000?1:2+$id%999)),'page');
  else check($item['type']==='post'&&$item['cats']===[($id-1)%500+1],'category');
  if($id<=50000&&$id%5===0)check(str_contains($item['body'],sprintf('/%05d.jpg',intdiv($id,5))),'inline image');
 }
 if($kind==='photo'){
  $size=$item['size'];$digest=$item['hash']??'';
  check($size>0&&isset($hashes[$digest])&&basename($item['url'])===sprintf('%05d.jpg',$hashes[$digest]),'missing or duplicated image');
  unset($hashes[$digest]);
  $ctx=hash_init('sha256');
  check(hash_update_stream($ctx,$fh,$size)===$size&&hash_final($ctx)===$digest,'media mismatch');
  $bytes+=$size;
 }
}
fclose($fh);
check($complete&&$counts===$expected&&$bytes===$expectedBytes&&!$hashes,'totals');
if($typo){
 $counts['page']=$counts['post'];$counts['post']=0;
}
$report+=['records'=>$counts,'excluded'=>3,'media_bytes'=>$bytes,'verified'=>['footer','chain','IDs','relationships','inline media','private content excluded','UTF-8','10000 unique SHA-256 digests vs source']];
if(!is_dir(dirname($dest)))mkdir(dirname($dest),0777,true);
check(!file_exists($dest)&&rename($partial,$dest),'publish');
$json=json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
file_put_contents("$bench/reports/to-$cms.json",$json);
echo $json;
