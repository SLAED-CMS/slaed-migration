<?php
if(PHP_SAPI!=='cli')exit;
if(!chdir(dirname(__DIR__,2).'/runtime/wd'))exit(1);
if(!preg_match('/^wd[a-f0-9]{10}$/D',json_decode(file_get_contents('wd.json'))->id))exit(2);
$dirs=['wp/public/wp-content/uploads','dle/upload/uploads/posts'];
foreach($dirs as $dir)if(!is_dir($dir))mkdir($dir,0755,true);
for($n=1;$n<=10000;$n++){
 $name=sprintf('%05d.jpg',$n);
 $src='../media/'.$name;
 for($j=0;!is_file($src)&&$j<120;++$j)sleep(1);
 if(!is_file($src))throw new Exception('Media unavailable');
 foreach($dirs as $dir){
 $dest=$dir.'/'.$name;
 if(!is_file($dest)&&!@link($src,$dest)&&!copy($src,$dest))throw new Exception("Cannot create $dest");
 if(filesize($src)!==filesize($dest))throw new Exception("Size $dest");
 }
 if($n%1000===0)echo $n,"\n";
}
