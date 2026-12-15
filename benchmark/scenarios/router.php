<?php
if(PHP_SAPI!=='cli-server'||$_SERVER['REMOTE_ADDR']!=='127.0.0.1'||parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)!=='/migrate.php'){http_response_code(404);exit;}
$benchRoot=dirname($_SERVER['DOCUMENT_ROOT']);
register_shutdown_function(static function()use($benchRoot){
 file_put_contents($benchRoot.'/metrics.tsv',implode("\t",[round(1000*(microtime(true)-$_SERVER['REQUEST_TIME_FLOAT']),2),memory_get_peak_usage(true),http_response_code()?:200])."\n",FILE_APPEND);
});
return false;