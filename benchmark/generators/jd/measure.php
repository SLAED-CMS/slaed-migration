<?php
if(PHP_SAPI==='cli-server' && $_SERVER['REQUEST_METHOD']==='POST' && $_SERVER['SCRIPT_NAME']==='/migrate.php'){
 $started=microtime(true);
 register_shutdown_function(static function()use($started){
     $file=dirname(__DIR__,2).'/runtime/jd/'.(int)$_SERVER['SERVER_PORT'].'.perf';
     file_put_contents($file,implode(',',[(int)(1000*(microtime(true)-$started)),memory_get_peak_usage(true),http_response_code()]).PHP_EOL,FILE_APPEND);
 });
}