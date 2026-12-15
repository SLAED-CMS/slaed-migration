<?php
if(PHP_SAPI!=='cli')exit;
$bench=dirname(__DIR__,2);
$cmd=$argv[1]??'link';
foreach(['typo3_src-13.4.42/fileadmin','october/storage/app/media'] as $folder){
 $path=$bench.'/runtime/to/'.$folder;
 if(!is_dir($path))mkdir($path,0777,true);
 for($n=1;$n<=10000;$n++){
  $file=sprintf('%05d.jpg',$n);
  $from=$bench.'/runtime/media/'.$file;
  $to="$path/$file";
  if($cmd==='link'){
   if(!is_file($from))throw new RuntimeException("Missing $file");
   if(!file_exists($to)&&!link($from,$to))throw new RuntimeException('link failed');
  }elseif($cmd==='unlink'&&is_file($to)&&is_file($from)&&filesize($from)===filesize($to))unlink($to);
 }
 echo "$folder $cmd complete\n";
}