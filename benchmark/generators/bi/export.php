<?php
if(PHP_SAPI!=='cli')exit(1);
$cms=$argv[1]??'';
if(!in_array($cms,['bitrix','instant'],true))exit(2);
$bench=dirname(__DIR__,2);
$root="$bench/runtime/bi";
$dir="$root/real$cms";
$dest="$bench/runtime/packages";
if(!is_dir($dest))mkdir($dest,0700,true);
if(!is_dir("$bench/reports"))mkdir("$bench/reports",0700,true);
$ic=$cms==='instant';
$base='http://127.0.0.1:'.($ic?18919:18918);
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
$privacy=($argv[2]??'')==='privacy';
check($privacy||!file_exists("$dest/$cms.slaed"),'Output already exists');
$verify=($argv[2]??'')==='verify';
$hashes=[];$expectedBytes=0;
foreach(glob("$bench/runtime/media/manifest-*.json") as $manifest){
    $m=json_decode(file_get_contents($manifest),true,4,JSON_THROW_ON_ERROR);
    $expectedBytes+=$m['bytes'];$hashes+=$m['hashes'];
}
check(count($hashes)===10000&&$expectedBytes>=5368709120,'Invalid source media manifest');
if(!$verify){
$h=curl_init("$base/migrate.php");
curl_setopt_array($h,[CURLOPT_TIMEOUT=>60,CURLOPT_COOKIEFILE=>'',CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADERFUNCTION=>function($h,$l){
    global $headers;if(str_contains($l,':')){[$k,$v]=explode(':',$l,2);$headers[strtolower($k)]=trim($v);}
    return strlen($l);
}]);
function callPage($data=null,$expect=200){
    global $h,$headers;
    $headers=[];
    if($data!==null)curl_setopt($h,CURLOPT_POSTFIELDS,$data);
    $res=curl_exec($h);$status=curl_getinfo($h,CURLINFO_RESPONSE_CODE);
    check($res!==false&&$status===$expect,'Unexpected HTTP status '.$status.' '.curl_error($h).' '.substr(strip_tags($res),0,100));
    return $res;
}
check(preg_match('~id="proofFile">(slaed-[a-f0-9]{32}\.txt)<~',callPage(null,403),$m),'No hosting proof');
$proof=$dir.'/'.$m[1];
check(file_put_contents($proof,'')===0,'Proof file');
register_shutdown_function(fn()=>unlink($proof));
check(preg_match('~source=true,token="([a-f0-9]+)"~',callPage(),$m),'No token');
$form=['op'=>'export','scope'=>$ic?'news,articles,pages':'1,2','profiles'=>'1','wm_lang'=>'en','token'=>$m[1]];
callPage(['token'=>'invalid']+$form,403);
if($privacy){
    $form['profiles']='0';
    $form['scope']=$ic?'pages':'2';
    callPage(['scope'=>$ic?'unknown':'3']+$form,422);
    $res=callPage($form);$cursor=$headers['x-wm-cursor'];
    check(json_decode(trim($res),true,64,JSON_THROW_ON_ERROR)[0]==='start','Missing manifest');
    callPage(['cursor'=>$cursor,'profiles'=>'1']+$form,422);
    callPage(['cursor'=>$cursor,'scope'=>$ic?'news':'1']+$form,422);
    callPage(['cursor'=>$cursor.'a']+$form,422);
    $requests=1;$posts=0;$lat=[];
    do{
        $t=microtime(true);
        $s=callPage($form+['cursor'=>$cursor]);
        $lat[]=microtime(true)-$t;
        $cursor=$headers['x-wm-cursor'];
        check(++$requests<130,'Too many requests');
        foreach(explode("\n",trim($s)) as $line){
            if($line==='')continue;
            [$type,$id,$item]=json_decode($line,true,64,JSON_THROW_ON_ERROR);
            if($type==='end')continue;
            check($type==='post'&&$item['author']===0,'Profile disclosure');
            ++$posts;
            check($id===($ic?$posts*10+3:$posts+50000),'Unexpected scope');
        }
    }while($cursor!=='done');
    check($posts===1000,'Page count');
    sort($lat);
    $audit=['source'=>$cms,'scope'=>$form['scope'],'profiles'=>false,'user_records'=>0,'anonymous_posts'=>$posts,
        'requests'=>$requests,'unknown_or_restricted_scope'=>422,'profile_option_changed'=>422,'scope_changed'=>422,
        'tampered_cursor'=>422,'memory_limit'=>'128M','max_execution_time'=>30,'http_p95_ms'=>round(1000*$lat[(int)(.95*count($lat))],2)];
    $json=json_encode($audit,JSON_PRETTY_PRINT)."\n";
    check(file_put_contents("$bench/reports/bi-$cms-privacy.json",$json)===strlen($json),'Report');
    echo $json;exit;
}
}else{
    $log=file_get_contents("$root/$cms-export.log");
    foreach(['[403]: GET','[200]: GET','[403]: POST'] as $required)check(str_contains($log,$required.' /migrate.php'),'Incomplete log');
    $requests=preg_match_all('~^\[([^\]]+)\].*\[200\]: POST /migrate\.php~m',$log,$matches);
    check($requests>5100,'Missing POSTs');
    $seconds=strtotime(end($matches[1]))-strtotime($matches[1][0]);
}
$start=microtime(true);
$fp=fopen("$root/$cms.part",$verify?'rb':'wb');
$cursor='';$chain=str_repeat('0',64);$counts=['start'=>0,'user'=>0,'cat'=>0,'post'=>0,'photo'=>0];$last=$counts;
$media=$pages=$bytes=0;$seen=$lat=[];$end=false;
do{
    if($verify){
        $s=fgets($fp,16777217);
        check($s!==false,'Truncated file');
        $record=json_decode($s,true,64,JSON_THROW_ON_ERROR);
        if($record[0]==='photo'){
            $expectedLength=$record[2]['size'];
            check($expectedLength>0&&$expectedLength<=16777216,'Invalid JPEG length');
            $s.=fread($fp,$expectedLength);
        }
        $cursor=$record[0]==='end'?'done':'continue';
    }else{
    $time=microtime(true);
    $s=callPage($form+['cursor'=>$cursor]);
    $lat[]=microtime(true)-$time;
    $next=$headers['x-wm-cursor']??'';
    check($next!==''&&$next!==$cursor,'Missing or unchanged cursor');
    $cursor=$next;
    check(fwrite($fp,$s)===strlen($s),'Write failed');
    }
    $bytes+=strlen($s);
    for($i=0;$i<strlen($s);){
        check(!$end,'Data after end');
        $j=strpos($s,"\n",$i);check($j!==false,'Truncated row');
        $l=substr($s,$i,$j-$i+1);$i=$j+1;
        [$kind,$id,$v]=json_decode($l,true,64,JSON_THROW_ON_ERROR);
        if($kind==='end'){
            check($id===array_sum($counts)&&$v===$chain,'Chain mismatch');
            $end=true;continue;
        }
        check(!str_contains($l,'NEVER_EXPORT'),'Filtered row exported');
        check(isset($counts[$kind])&&$id>0&&(int)$v['id']===$id,'Unexpected record');
        if($kind!=='photo')check($id>$last[$kind],'Duplicate/out of sequence '.$kind);
        $last[$kind]=$id;
        ++$counts[$kind];
        $chain=hash('sha256',$chain.$l);
        if($kind==='start'){
            $excluded=$v['excluded'];
            check($v['source']===$cms&&$excluded===($ic?17:5),'Wrong source/exclusions '.$excluded);
        }
        if($kind==='post'){
            $num=$ic?intdiv($id,10):$id;
            $page=$ic&&$id%10===3;
            check($v['type']===($page?'page':'post'),'Page mapping');
            check($v['author']===1+$num%5000,'Author mismatch');
            $cat=$ic?($page?[]:[(2+$num%250)*10+$id%10]):($num>50000?[]:[1+$num%500]);
            check($v['cats']===$cat,'Category mismatch #'.$id);
            if($page)++$pages;
        }
        if($kind==='photo'){
            $len=$v['size'];
            check($len>0&&$i+$len<=strlen($s),'Missing photo '.$id);
            $hash=hash('sha256',substr($s,$i,$len));
            check($hash===$v['hash']&&isset($hashes[$hash])&&!isset($seen[$hash])&&str_ends_with($v['url'],sprintf('/demo/%05d.jpg',$hashes[$hash])),'JPEG hash or duplicate');
            $seen[$hash]=1;$media+=$len;$i+=$len;
        }
    }
    if($verify)continue;
    check((int)$headers['x-wm-count']===array_sum($counts),'Counter mismatch');
    if(count($lat)%250===0||count($lat)<3)printf("%s requests=%d posts=%d images=%d elapsed=%.1fs\n",$cms,count($lat),$counts['post'],$counts['photo'],microtime(true)-$start);
}while($cursor!=='done');
if($verify)check(ftell($fp)===filesize("$root/$cms.part"),'Trailing data');
fclose($fp);
check($end&&array_values($counts)===[1,5000,500,51000,10000]&&$pages===($ic?1000:0)&&$media===$expectedBytes,'Dataset mismatch '.json_encode([$counts,$pages,$media]));
$elapsed=microtime(true)-$start;sort($lat);
$timing=$verify?['http_requests'=>$requests,'duration_server_log_sec'=>$seconds,'duration_granularity_sec'=>1,'offline_recheck_sec'=>round($elapsed,3)]:
    ['http_requests'=>count($lat),'duration_including_checks_sec'=>round($elapsed,3),'http_p95_ms'=>round(1000*$lat[(int)(.95*count($lat))],2),
    'http_max_ms'=>round(1000*max($lat),2)];
$result=['source'=>$cms,'installer_version'=>$ic?'2.18.3':'26.150.0','authenticated_http'=>true,'php'=>PHP_VERSION,'script_sha256'=>hash_file('sha256',"$dir/migrate.php"),'memory_limit'=>'128M','max_execution_time'=>30,
    ...$timing,'counts'=>$counts,'pages_within_posts'=>$pages,'excluded'=>$excluded,
    'raw_media_bytes'=>$media,'package_bytes'=>$bytes,'verified_record_chain'=>$chain,'unique_sha256'=>count($seen),
    'checks'=>['hosting_proof','invalid_token_rejected','no_hidden_sentinels','increasing_ids','authors','category_links','post_types','all_image_hashes','source_manifest_hash_and_path','record_chain']];
$json=json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
check(file_put_contents("$bench/reports/bi-$cms.json",$json)===strlen($json),'Report');
check(rename("$root/$cms.part","$dest/$cms.slaed"),'Publish');
echo $json;