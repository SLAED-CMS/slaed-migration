<?php
require __DIR__.'/db.php';
if($action!=='export') exit(2);
$port=$cms==='typo3'?18916:18917;
$dest=$bench.'/runtime/packages/'.$cms.'.slaed';
$partial=$dir.'/'.$cms.'.part';
$memory="$dir/$cms.memory";
if(file_exists($dest)||file_exists($partial)||file_exists("$root/migrate.php"))throw new RuntimeException("Previous run found");
copy($bench.'/../dist/migrate.php',"$root/migrate.php");
$exporter=hash_file('sha256',"$root/migrate.php");
file_put_contents($memory,'');
$proc=proc_open([PHP_BINARY,'-d','opcache.enable_cli=1','-d','memory_limit=128M','-d','max_execution_time=30','-S',"127.0.0.1:$port",'-t',$root,__DIR__.'/router.php'],[STDIN,['file',"$dir/$cms.log",'w'],['file',"$dir/$cms.log",'a']],$pipes,$root);
$marker=null;
try{
 usleep(650000);
 if(!proc_get_status($proc)['running']) throw new RuntimeException("Server unavailable");
 $client=curl_init("http://127.0.0.1:$port/migrate.php?wm_lang=en");
 $headers=[];
 curl_setopt_array($client,[CURLOPT_PROXY=>'',CURLOPT_TIMEOUT=>90,CURLOPT_COOKIEFILE=>'',CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADERFUNCTION=>function($ch,$line)use(&$headers){
 if(str_contains($line,':')){[$k,$v]=explode(':',$line,2);$headers[strtolower($k)]=trim($v);}
 return strlen($line);
 }]);
 $get=curl_exec($client);
 if(curl_getinfo($client,CURLINFO_RESPONSE_CODE)!==403||!preg_match('~id="proofFile">(slaed-[a-f0-9]{32}\.txt)~',$get,$matches))throw new RuntimeException("Expected proof challenge, HTTP ".curl_getinfo($client,CURLINFO_RESPONSE_CODE));
 $marker="$root/".$matches[1];
 fclose(fopen($marker,'xb'));
 $get=curl_exec($client);
 if(curl_getinfo($client,CURLINFO_RESPONSE_CODE)!==200||!preg_match('~const source=true,token="([a-f0-9]+)"~',$get,$matches))throw new RuntimeException("Missing token, HTTP ".curl_getinfo($client,CURLINFO_RESPONSE_CODE));
 $token=$matches[1];
 $cursor='';$times=[];$since=hrtime(true);
 $out=fopen($partial,'xb');
 do {
  $start=hrtime(true);
  $headers=[];
  curl_setopt($client,CURLOPT_POSTFIELDS,http_build_query(['op'=>'export','wm_lang'=>'en','scope'=>'1','profiles'=>'1','cursor'=>$cursor,'token'=>$token]));
  $result=curl_exec($client);
  if($result===false||curl_getinfo($client,CURLINFO_RESPONSE_CODE)!==200||!isset($headers['x-wm-cursor']))throw new RuntimeException("HTTP ".curl_getinfo($client,CURLINFO_RESPONSE_CODE)." / ".curl_error($client)." at ".count($times));
  if(fwrite($out,$result)!==strlen($result))throw new RuntimeException("Short write");
  $cursor=$headers['x-wm-cursor'];
  $times[]=(hrtime(true)-$start)/1000000;
  if(count($times)%100===0||count($times)===1||$cursor==='done'){
   $status=sprintf("%s requests=%d stage=%s records=%s MB=%.1f elapsed=%.2fs\n",$cms,count($times),$headers['x-wm-stage'],$headers['x-wm-count'],ftell($out)/1e6,(hrtime(true)-$since)/1e9);
   echo $status;file_put_contents("$dir/$cms.status",$status);
  }
  if(count($times)>12000)throw new RuntimeException('Request limit');
 }while($cursor!=='done');
 fclose($out);
 $elapsed=round((hrtime(true)-$since)/1e9,3);
}finally{
 if($marker&&is_file($marker))unlink($marker);
 proc_terminate($proc);
 proc_close($proc);
 unlink("$root/migrate.php");
}
sort($times);
$report=[
 'source'=>$cms,'environment'=>$cms==='typo3'?'TYPO3 13.4.42 official setup + SQL fixtures':'RainLab Blog 2.0.2 CREATE migrations on Illuminate Database, simulated October markers, no licensed core',
 'php'=>PHP_VERSION,'database'=>$p->getAttribute(PDO::ATTR_SERVER_VERSION),'memory_limit'=>'128M','max_execution_time'=>30,'exporter_sha256'=>$exporter,
 'authenticated_http'=>true,'post_requests'=>count($times),'elapsed_s'=>$elapsed,'median_ms'=>round($times[intdiv(count($times),2)],2),
 'p95_ms'=>round($times[(int)ceil(.95*count($times))-1],2),'max_ms'=>round(max($times),2),'peak_bytes'=>max(array_map('intval',file($memory))),
 'package_bytes'=>filesize($partial),
];
file_put_contents("$dir/$cms.export.json",json_encode($report,JSON_PRETTY_PRINT));
