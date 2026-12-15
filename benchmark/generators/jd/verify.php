<?php
// This parser is independent of the migrator. It checks bytes, relations and seeded values.
if (PHP_SAPI !== 'cli') exit;
chdir(dirname(__DIR__,2).'/runtime/jd');
$site=$argv[1];
$mode=$argv[2];
if (!in_array($site,['joomla5','joomla6','drupal'],true) || !in_array($mode,['smoke','full','repeat'],true)) exit(2);
$full=$mode!=='smoke';
$dr=$site==='drupal';
$file="$site-$mode.part";
$report="../../reports/jd-$site-$mode.json";

function check($ok,$msg) {
    if (!$ok) throw new RuntimeException($msg);
}

$info=json_decode(file_get_contents($report),true,32,JSON_THROW_ON_ERROR);
check($info['bytes']===filesize($file),'size mismatch');
$expected=[
    'start'=>1, 'user'=>$full?5000:5, 'cat'=>($full?500:5)+($dr?0:1),
    'tag'=>$full?2000:5, 'post'=>$full?50000:30, 'photo'=>$full?10000:3,
];
if ($dr) $expected+=['comment'=>$full?100000:60,'page'=>$full?1000:3];
$original=[];
if ($full) {
    foreach (glob('../media/manifest-*.json') as $manifest) {
        $media=json_decode(file_get_contents($manifest),true,16,JSON_THROW_ON_ERROR);
        foreach ($media['hashes'] as $sha=>$i) $original[$i]=$sha;
    }
    check(count($original)===10000,'shared JPEG manifest');
}

$stream=fopen($file,'rb');
$chain=str_repeat('0',64);
$verify=hash_init('sha256');
$body=hash_init('sha256');
$rows=$mediaBytes=$pending=$replies=0;
$keys=$counts=$hashes=$covers=[];
while ($line=fgets($stream)) {
    hash_update($verify,$line);
    [$kind,$id,$item]=json_decode($line,true,32,JSON_THROW_ON_ERROR);
    if ($kind==='end') {
        check($rows===$id && $chain===$item && ftell($stream)===filesize($file),'footer');
        break;
    }
    if (!$rows) {
        check($kind==='start' && $item['source']===($dr?'drupal':'joomla'),'start missing');
        check($item['excluded']===($dr?1:3),'negative controls');
        $info['manifest']=$item;
        unset($info['manifest']['home']);
    }
    if ($kind!=='start') hash_update($body,$line);
    $rows++;
    $chain=hash('sha256',$chain.$line);
    check(isset($expected[$kind]) && $id>0 && $id===$item['id'] && !isset($keys[$kind][$id]),"unexpected $kind #$id");
    $keys[$kind][$id]=true;
    check(!str_contains($line,'NEVER_EXPORT'),'private item');
    if ($kind==='photo') {
        $size=$item['size'];
        check($size>0 && $size<1048576,'invalid media size '.$item['url']);
        $data=fread($stream,$size);
        check(strlen($data)===$size,'short media');
        hash_update($verify,$data);
        hash_update($body,$data);
        $digest=hash('sha256',$data);
        $name=basename($item['url']);
        $i=(int)$name;
        $reference=$full?($original[$i]??''):hash_file('sha256','../media/'.$name);
        check($name===sprintf('%05d.jpg',$i) && $item['hash']===$digest && $reference===$digest,'media mismatch');
        if (!$dr) check(($covers[$id]??0)===$i,'cover mismatch');
        $hashes[$digest]=true;
        $mediaBytes+=$size;
    }
    if ($kind==='post') {
        check(isset($keys['user'][$item['author']]),'author missing');
        check(str_contains($item['body'],"Контроль $site-$id · Łódź • Français"),'body encoding');
        if ($item['type']==='page') {
            $kind='page';
        } else {
            $cat=($dr?1:10001)+($id-1)%($full?500:5);
            $tag=($dr?$expected['cat']+1:2)+($id-1)%$expected['tag'];
            check($item['cats']===[$cat] && isset($keys['cat'][$cat]),"category #$id");
            check($item['tags']===[$tag] && isset($keys['tag'][$tag]),"tag #$id");
            if ($id<=$expected['photo']) {
                if ($dr) check(str_contains($item['body'],sprintf('/jd/%05d.jpg',$id)),'inline image');
                else $covers[$item['cover']]=$id;
            }
        }
    }
    if ($kind==='comment') {
        check(isset($keys['post'][$item['post']],$keys['user'][$item['author']]),'node or author missing');
        check($item['post']===intdiv($id+1,2) && $item['parent']===($id%2?0:$id-1),'reply mismatch');
        check($item['approved']===(int)($id%10!==0),'publication mismatch');
        if (!$item['approved']) $pending++;
        if ($item['parent']) $replies++;
    }
    $counts[$kind]=($counts[$kind]??0)+1;
}
fclose($stream);
check($kind==='end' && $rows===$info['count'],'incomplete');
check($info['sha256']===hash_final($verify),'disk mismatch');
foreach ($expected as $type=>$n) check(($counts[$type]??0)===$n,"$type $n expected, got ".($counts[$type]??0));
check(count($hashes)===$expected['photo'],'non-unique');
if ($full) check($mediaBytes>=5*1024**3,'too few media bytes');
$info=array_merge($info,compact('counts','mediaBytes','pending','replies'));
$info['uniquePhotos']=count($hashes);
$info['bodySha256']=hash_final($body);
if ($mode==='repeat') {
    $previous=json_decode(file_get_contents("../../reports/jd-$site-full.json"),true,32,JSON_THROW_ON_ERROR);
    $m1=$info['manifest'];
    $m2=$previous['manifest'];
    unset($m1['created'],$m2['created']);
    check($m1===$m2 && $info['bodySha256']===$previous['bodySha256'],'replay mismatch');
    $info['replayMatched']=true;
}

// Preserve separate measurements when a controlled in-place build upgrade occurred in the initial run.
function statsForBuild(array $rows,string $build): array {
    $durations=array_column($rows,0);
    sort($durations,SORT_NUMERIC);
    $n=count($durations);
    check($n>0,'empty phase');
    return [
        'build'=>$build, 'requests'=>$n, 'phpSeconds'=>array_sum($durations)/1000,
        'p50PhpMs'=>$durations[(int)ceil(.5*$n)-1], 'p95PhpMs'=>$durations[(int)ceil(.95*$n)-1],
        'maxPhpMs'=>max($durations), 'peakBytes'=>max(array_column($rows,1)),
    ];
}
if ($mode==='full' && is_file("$site-switch.json")) {
    $event=json_decode(file_get_contents("$site-switch.json"),true,16,JSON_THROW_ON_ERROR);
    $smoke=json_decode(file_get_contents("../../reports/jd-$site-smoke.json"),true,32,JSON_THROW_ON_ERROR);
    $oldCount=$event['afterPostRequests']-$smoke['requests'];
    $port=['joomla5'=>18911,'joomla6'=>18912,'drupal'=>18913][$site];
    $rows=array_slice(file("$port.perf",FILE_IGNORE_NEW_LINES),$smoke['requests'],$info['requests']);
    $rows=array_map(fn($line)=>array_map('intval',explode(',',$line)),$rows);
    check(count($rows)===$info['requests'] && array_unique(array_column($rows,2))===[200],'HTTP status');
    check($info['build']===$event['old'] && $oldCount>0 && $oldCount<$info['requests'],'switch metadata');
    $info['builds']=[
        statsForBuild(array_slice($rows,0,$oldCount),$event['old']),
        statsForBuild(array_slice($rows,$oldCount),$event['new']),
    ];
    $info['buildAtStart']=$info['build'];
    unset($info['build']);
    $info['switchedUtc']=$event['utc'].'Z';
    $info['continuousCursor']=true;
}
$info['verified']=true;
echo json_encode($counts),PHP_EOL;
if ($mode==='full') {
    $dest='../packages/'.$site.'.slaed';
    check(!is_file($dest) && rename($file,$dest),'publish');
}
file_put_contents($report,json_encode($info,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n");
