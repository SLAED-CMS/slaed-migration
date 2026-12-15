<?php
if(PHP_SAPI!=='cli-server'||parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)!=='/migrate.php'){
 http_response_code(404);
 exit;
}
$log=dirname(__DIR__,2).'/runtime/to/'.($_SERVER['SERVER_PORT']==18916?'typo3':'october').'.memory';
register_shutdown_function(static function()use($log){file_put_contents($log,memory_get_peak_usage(true)."\n",FILE_APPEND);});
require $_SERVER['DOCUMENT_ROOT'].'/migrate.php';
