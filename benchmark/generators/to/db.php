<?php
if (PHP_SAPI!=='cli') exit;
ini_set('zend.exception_ignore_args','1');
$cms=$argv[1]??'';
if(!in_array($cms,['typo3','october'],true))exit(2);
$action=$argv[2]??'';
$bench=dirname(__DIR__,2);
$dir=$bench.'/runtime/to';
$root=$dir.'/'.($cms==='typo3'?'typo3_src-13.4.42':'october');
$cred=$dir.'/'.$cms.'.private.json';
if(in_array($action,['init','drop'],true)){
 $cfg=getenv('SLAED_DB_CONFIG');
 if(!$cfg||!is_file($cfg))throw new RuntimeException('Set SLAED_DB_CONFIG for the isolated local database host.');
 $d=(require $cfg)['db'];
 $p=new PDO('mysql:host='.$d['host'].';charset=utf8mb4',$d['uname'],$d['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
}
if($action==='init'){
 if(!is_dir($dir))mkdir($dir,0700,true);
 if(file_exists($cred))exit(3);
 $name='bto'.bin2hex(random_bytes(6));$pass='Xy7.'.bin2hex(random_bytes(20));$host=$d['host'];
 $p->exec("CREATE DATABASE $name CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
 $p->exec("CREATE USER '$name'@'localhost' IDENTIFIED BY '$pass'");
 $p->exec("GRANT ALL ON $name.* TO '$name'@'localhost'");
 file_put_contents($cred,json_encode(compact('name','pass','host')));
 echo "Database ready\n";exit;
}
$c=json_decode(file_get_contents($cred),true,4,JSON_THROW_ON_ERROR);
['name'=>$name,'pass'=>$pass,'host'=>$host]=$c;
if(!preg_match('/^bto[a-f0-9]{12}$/D',$name))exit(4);
if($action==='drop'){
 if(!is_file($bench.'/runtime/packages/'.$cms.'.slaed'))exit(5);
 $p->exec("DROP DATABASE $name");$p->exec("DROP USER '$name'@'localhost'");
 $config=$root.($cms==='typo3'?'/typo3conf/system/settings.php':'/.env');
 if(is_file($config)&&str_contains(file_get_contents($config),$name))unlink($config);
 unlink($cred);echo "Dropped isolated $cms schema and account\n";exit;
}
$p=null;unset($d);
$p=new PDO("mysql:host=$host;dbname=$name;charset=utf8mb4",$name,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if($action==='schema'){
 foreach($p->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t){
 if(!in_array($t,['pages','fe_users','tt_content','sys_file_storage','sys_file','sys_file_reference','rainlab_blog_posts','rainlab_blog_categories','rainlab_blog_posts_categories']))continue;
 $raw=$p->query("SHOW COLUMNS FROM $t")->fetchAll(PDO::FETCH_ASSOC);
 echo $t,' ',count($raw),' #',$p->query("SELECT COUNT(*) FROM $t")->fetchColumn(),' required: ';
 foreach($raw as $col) if($col['Null']==='NO'&&$col['Default']===null)echo $col['Field'].' ';
 echo PHP_EOL;
 }
 exit;
}
if($action==='install'&&$cms==='typo3'){
 chdir($root);
 $env=['TYPO3_DB_DRIVER'=>'mysqli','TYPO3_DB_USERNAME'=>$name,'TYPO3_DB_PASSWORD'=>$pass,'TYPO3_DB_PORT'=>'3306','TYPO3_DB_HOST'=>$host,'TYPO3_DB_DBNAME'=>$name,'TYPO3_SETUP_ADMIN_EMAIL'=>'lab@example.org','TYPO3_SETUP_ADMIN_USERNAME'=>'labadmin','TYPO3_SETUP_ADMIN_PASSWORD'=>'Xs9?'.bin2hex(random_bytes(16)),'TYPO3_PROJECT_NAME'=>'SLAED Lab','TYPO3_SERVER_TYPE'=>'apache'];
 foreach($env as $k=>$v)putenv("$k=$v");
 $proc=proc_open([PHP_BINARY,'typo3/sysext/core/bin/typo3','setup','-n'],[STDIN,STDOUT,STDERR],$pipes);
 exit(proc_close($proc));
}
