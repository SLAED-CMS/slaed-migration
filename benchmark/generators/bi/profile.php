<?php
namespace SlaedMove;
if(PHP_SAPI!=='cli')exit;
$argv[1]??='instant';$argv[2]='inspect';
require __DIR__.'/source.php';
$ic=$cms==='instant';
$sourceInfo=['db'=>$p,'prefix'=>$ic?'in_':'b_','home'=>'https://example.org','pick'=>$ic?['news','articles','pages']:[1,2],'profiles'=>true,'folder'=>'upload','media'=>$site.'/upload','version'=>'2.18.3'];
$wmCms=$cms;
require dirname(__DIR__,3).'/core/package.php';
require dirname(__DIR__,3).'/core/hosting.php';
require dirname(__DIR__,3)."/adapters/$cms.php";
$batch=__NAMESPACE__.'\\'.$cms.'Batch';
$total=0;
foreach(['start'=>[0],'post'=>$ic?[0,31,100003,200001,249982,250002]:[0,10000,30000,50998],'cat'=>[0,62,503,2300]] as $mode=>$keys){
 foreach($keys as $last){
    $start=microtime(true); [$rows,$at,$more]=$batch($mode,$last,$total);
    printf("%s cursor %d=>%d time %.2fms %s\n",$mode,$last,$at,1000*(microtime(true)-$start),implode(',',array_map(fn($v)=>$v[1]['id'],array_slice($rows,0,10))));
 }
}