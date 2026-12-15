<?php
if(PHP_SAPI!=='cli-server')exit;
register_shutdown_function(static function(){
    $file=dirname(__DIR__,2).'/runtime/me/'.($_SERVER['SERVER_PORT']==18914?'modx':'evo').'.metrics';
    file_put_contents($file,implode(',', [http_response_code(),memory_get_peak_usage(true),ini_get('memory_limit'),ini_get('max_execution_time')])."\n",FILE_APPEND);
});
