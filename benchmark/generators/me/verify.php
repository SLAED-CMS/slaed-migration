<?php
if(PHP_SAPI!=='cli'||!isset($pd))exit(1);
$report=json_decode(file_get_contents($pre),true,20,JSON_THROW_ON_ERROR);
$hashes=[];
foreach(glob("$base/runtime/media/manifest-*.json") as $m){
    $hashes+=json_decode(file_get_contents($m),true,16,JSON_THROW_ON_ERROR)['hashes'];
}
ensure(count($hashes)===10000,'missing source manifest or duplicate media');
$stream=fopen($part,'rb');
$counts=['start'=>0,'user'=>0,'page'=>0,'photo'=>0];$bytes=$roots=$links=0;
$hash=str_repeat('0',64);$done=false;$start=microtime(true);
while(($line=fgets($stream,16777217))!==false){
    ensure(!str_contains($line,'NEVER_EXPORT'),'excluded record found');
    [$kind,$id,$item]=json_decode($line,true,32,JSON_THROW_ON_ERROR);
    if($kind==='end'){
        ensure($id===array_sum($counts)&&$item===$hash&&fgetc($stream)===false,'footer');
        $done=true;break;
    }
    ensure(is_int($id)&&$id>0&&(int)$item['id']===$id,'id');
    $hash=hash('sha256',$hash.$line);
    if($kind==='start'){
        ensure($id===1&&$item['source']===$cms&&$item['excluded']===6&&$item['format']==='SLAED-MIGRATION-1','manifest');
        $report['manifest']=$item;
        $home=$item['home'];
    }elseif($kind==='user'){
        ensure($id===$counts['user']+1&&$item['login']==="{$cms}user$id"&&$item['email']==="{$cms}user$id@example.org","user $id");
    }elseif($kind==='post'){
        $kind='page';
        $parent=$id<=1000?0:1+($id-1001)%1000;
        if(!$parent)++$roots;
        ensure($item['type']==='page'&&$id===$counts['page']+1&&$item['parent']===$parent&&$item['author']===1+($id-1)%5000,"relations $id");
        ensure($item['slug']==="$cms-$id"&&$item['intro']==="Анонс $id"&&str_contains($item['body'],'Київ 🏞️'),"unicode $id");
        if($parent&&$id%5===0)ensure(str_contains($item['body'],sprintf('%s/assets/me/%05d.jpg',$home,intdiv($id-1000,5))),"photo URL $id");
        if($parent&&$id%100===0){
            ensure(str_contains($item['body'],'href="/index.php?id='.$parent.'"'),"link $id");
            ++$links;
        }
    }elseif($kind==='photo'){
        $index=$counts['photo']+1;
        ensure($item['url']===sprintf('%s/assets/me/%05d.jpg',$home,$index)&&$id===hexdec(substr(hash('sha256',$item['url']),0,13)),"media ID $index");
        $size=$item['size'];
        ensure($size>0&&($hashes[$item['hash']]??null)===$index,"media manifest $index");
        $ctx=hash_init('sha256');
        ensure(hash_update_stream($ctx,$stream,$size)===$size&&hash_final($ctx)===$item['hash'],"media integrity $index");
        $bytes+=$size;
    }else throw new RuntimeException("unexpected $kind");
    ++$counts[$kind];
}
fclose($stream);
ensure($done&&$counts===['start'=>1,'user'=>5000,'page'=>51000,'photo'=>10000]&&$roots===1000&&$links===500&&$bytes>=5*1024**3,'final totals '.json_encode($counts));
$report+=['site'=>$cms,'mode'=>'full','transport'=>'Authenticated HTTP with hosting marker and CSRF token',
    'build'=>$report['scriptSha256'],'memoryLimitMiB'=>128,'requestLimitSeconds'=>30,
    'peakBytes'=>$report['server']['peakBytes'],'requests'=>$report['exportRequests'],
    'bytes'=>filesize($part),'sha256'=>hash_file('sha256',$part),'verified'=>true,'uniquePhotos'=>count($hashes),
    'count'=>array_sum($counts),'counts'=>$counts,'rootPages'=>$roots,'children'=>51000-$roots,'cmsLinks'=>$links,'mediaBytes'=>$bytes,
    'packageBytes'=>filesize($part),'chainSha256'=>$hash,'verifiedSeconds'=>round(microtime(true)-$start,3)];
ensure(file_put_contents("$base/reports/me-$cms.json",json_encode($report,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n")!==false,'report');
ensure(!file_exists($dest)&&rename($part,$dest),'move package');
echo "Verified $cms\n";
