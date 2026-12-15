<?php
if(PHP_SAPI!=='cli'||!isset($pd))exit(1);
$dest="$base/runtime/packages/$cms.slaed";
$part="$run/$cms.part";
$pre="$run/$cms.pre.json";
$metric="$run/$cms.metrics";
if(!is_dir(dirname($dest)))mkdir(dirname($dest),0700,true);
ensure(($cmd==='privacy')===file_exists($dest),'expected verified package for privacy only');
if($cmd==='verify'){require __DIR__.'/verify.php';exit;}
if($cmd==='export'){
    $folder="$site/assets/me";
    if(!is_dir($folder))mkdir($folder,0700,true);
    $media="$base/runtime/media";
    $deadline=time()+600;
    for($i=1;$i<=10000;$i++){
        $f=sprintf('%05d.jpg',$i);
        while(!file_exists("$media/$f")&&time()<$deadline)usleep(250000);
        if(!is_file("$folder/$f"))ensure(@link("$media/$f","$folder/$f")||copy("$media/$f","$folder/$f"),$f);
    }
    echo "$cms media ready\n";
}
$log=$cmd==='privacy'?"$run/$cms-privacy-server.log":"$run/$cms-server.log";
ensure(copy(dirname($base).'/dist/migrate.php',"$site/migrate.php"),'copy');
if($cmd==='export')file_put_contents($metric,'');
$probe=@fsockopen('127.0.0.1',$port,$errno,$msg,1);
ensure(!$probe,"port $port occupied");
$server=proc_open([PHP_BINARY,'-d','zend_extension=opcache','-d','opcache.enable_cli=1','-d','memory_limit=128M',
    '-d','max_execution_time=30','-d','auto_prepend_file='.__DIR__.'/metrics.php','-S',"127.0.0.1:$port",'-t',$site],
    [['pipe','r'],['file',$log,'w'],['redirect',1]],$pipes,$site);
ensure(is_resource($server),'server');
fclose($pipes[0]);
try{
    for($i=0;$i<100;$i++){
        if($probe=@fsockopen('127.0.0.1',$port,$errno,$msg,1)){fclose($probe);break;}
        usleep(100000);
    }
    ensure(proc_get_status($server)['running'],'server failed');
    $ch=curl_init("http://127.0.0.1:$port/migrate.php?wm_lang=en");
    curl_setopt_array($ch,[CURLOPT_PROXY=>'',CURLOPT_COOKIEFILE=>'',CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_TIMEOUT=>50]);
    $request=static function(int $expected,?array $params=null)use($ch):array{
        if($params===null)curl_setopt($ch,CURLOPT_HTTPGET,true);
        else curl_setopt($ch,CURLOPT_POSTFIELDS,http_build_query($params));
        $response=curl_exec($ch);
        ensure(is_string($response),curl_error($ch));
        $status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
        $len=curl_getinfo($ch,CURLINFO_HEADER_SIZE);
        $body=substr($response,$len);
        ensure($status===$expected,"HTTP $status instead of $expected ".substr(strip_tags($body),0,160));
        return [substr($response,0,$len),$body];
    };
    [, $body]=$request(403);
    ensure(preg_match('~slaed-[a-f0-9]{32}\.txt~',$body,$matches)===1,'missing proof');
    $file="$site/".$matches[0];
    $fh=fopen($file,'xb');ensure(is_resource($fh),'marker');fclose($fh);$marker=$file;
    [, $body]=$request(200);
    ensure(preg_match('~const source=true,token="([a-f0-9]{64})"~',$body,$matches)===1,'missing token');
    $token=$matches[1];
    $request(403,['op'=>'export','token'=>'invalid']);
    if($cmd==='privacy'){require __DIR__.'/privacy.php';return;}
    $fp=fopen($part,'wb');
    $cursor='';$times=[];$begin=microtime(true);
    do{
        $params=['op'=>'export','token'=>$token,'profiles'=>'1','scope'=>'','cursor'=>$cursor];
        $start=microtime(true);
        [$headers,$body]=$request(200,$params);
        $times[]=round((microtime(true)-$start)*1000,3);
        ensure(preg_match('~^X-WM-Cursor: (.+)$~mi',$headers,$matches)===1,'cursor');
        $cursor=trim($matches[1]);
        if(count($times)===151){
            // Simulate retry from the last checkpoint after the successful response is lost.
            [$repeatHeaders,$repeatBody]=$request(200,$params);
            ensure($repeatBody===$body && str_contains($repeatHeaders,$cursor),'replay mismatch');
        }
        ensure(fwrite($fp,$body)===strlen($body),'write');
        $n=count($times);
        if($n===1||$n===151||$n%500===0)echo "$cms $n ".ftell($fp).' bytes in '.round(microtime(true)-$begin,2)."s\n";
        ensure($n<=5300,'request limit');
    }while($cursor!=='done');
    fclose($fp);
    $duration=round(microtime(true)-$begin,3);
    sort($times);
    $peak=0;$responses=[];
    foreach(file($metric,FILE_IGNORE_NEW_LINES) as $line){
        [$status,$memory,$limit,$timeout]=explode(',',$line);
        ensure($limit==='128M' && $timeout==='30','unexpected server limits');
        $peak=max($peak,(int)$memory);
        $responses[$status]=($responses[$status]??0)+1;
    }
    ensure($peak>0,'metrics missing');
    $report=['cms'=>$cms,'archive'=>basename($site),'installerVersion'=>$cms==='modx'?'3.2.4-pl':'3.5.11',
        'php'=>PHP_VERSION,'database'=>$pd->query("SELECT VERSION()")->fetchColumn(),'scriptSha256'=>hash_file('sha256',"$site/migrate.php"),
        'server'=>['memory_limit'=>$limit,'max_execution_time'=>(int)$timeout,'peakBytes'=>$peak,'responses'=>$responses],
        'seconds'=>$duration,'exportRequests'=>$n,'repeatedRequest'=>151,'p50ms'=>$times[intdiv($n,2)],'p95ms'=>$times[(int)floor(0.95*$n)],'maxMs'=>max($times)];
    file_put_contents($pre,json_encode($report,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT));
    echo "$cms exported in $duration seconds\n";
}finally{
    proc_terminate($server);proc_close($server);
    if(isset($marker))unlink($marker);
}
require __DIR__.'/verify.php';
