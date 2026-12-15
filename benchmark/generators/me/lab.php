<?php
declare(strict_types=1);
// Only local test databases created by this invocation family. No production table is queried.
if (PHP_SAPI!=='cli') exit(1);
$base=dirname(__DIR__,2);
$run=$base.'/runtime/me';
if(!is_dir($run))mkdir($run,0700,true);
$cms=$argv[1]??'';
if(!in_array($cms,['modx','evo'],true))throw new RuntimeException('modx|evo');
$cmd=$argv[2]??'';
$site=$run.'/'.($cms==='modx'?'modx-3.2.4-pl':'evolution-3.5.12');
$port=($cms==='modx'?18914:18915);
$stateFile=$run.'/'.$cms.'.private.json';
function ensure(bool $test,string $reason):void{if(!$test)throw new RuntimeException($reason);}
function rootPdo():PDO{
    $d=(require (getenv('SLAED_DB_CONFIG') ?: throw new RuntimeException('Set SLAED_DB_CONFIG to a local test configuration')))['db'];
    return new PDO('mysql:host='.$d['host'].';charset=utf8mb4',$d['uname'],$d['pass']);
}
if($cmd==='create'){
    ensure(!file_exists($stateFile),'existing lab');
    $name='sme'.bin2hex(random_bytes(6));
    $pw=bin2hex(random_bytes(20));$admin=bin2hex(random_bytes(20));
    $host=(require (getenv('SLAED_DB_CONFIG') ?: throw new RuntimeException('Set SLAED_DB_CONFIG to a local test configuration')))['db']['host'];
    ensure(str_starts_with(gethostbyname($host),'127.'),'local databases only');
    $db=rootPdo();
    $db->exec("CREATE DATABASE $name CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    file_put_contents($stateFile,json_encode(compact('name','pw','admin','host')));
    $db->exec("CREATE USER '$name'@'localhost' IDENTIFIED BY '$pw'");
    $db->exec("GRANT ALL ON $name.* TO '$name'@'localhost'");
    echo 'Created '.$cms.PHP_EOL; exit;
}
if($cmd==='fetch'){
    $url=$cms==='modx'?'https://modx.s3.amazonaws.com/releases/3.2.4/modx-3.2.4-pl.zip':'https://codeload.github.com/evolution-cms/evolution/zip/refs/tags/3.5.12';
    $sha=$cms==='modx'?'2f594240d58c1c003de89eb5f50f615ee177ec624f48d8494476197048b7adc2':'441c4d6e011b42ceeed672f040cc9201e1d0032efb353394037afc0acd94e46f7';
    $zip=$run.'/'.$cms.'.zip';
    if(!is_file($zip))ensure(copy($url,$zip),'download');
    ensure(hash_file('sha256',$zip)===$sha && !file_exists($site),'archive hash or existing site');
    $z=new ZipArchive(); ensure($z->open($zip)===true && $z->extractTo($run),'extract');
    exit;
}
ensure(file_exists($stateFile),'run create');
$c=json_decode(file_get_contents($stateFile),true,8,JSON_THROW_ON_ERROR);
$name=$c['name'];$host=$c['host'];$pw=$c['pw'];$admin=$c['admin'];
ensure((bool)preg_match('/^sme[a-f0-9]{12}$/D',$name),'name');
$pd=new PDO("mysql:host=$host;dbname=$name;charset=utf8mb4",$name,$pw);
ensure($pd->query('SELECT DATABASE()')->fetchColumn()===$name,'database mismatch');
if($cmd==='dispose'){
    $db=rootPdo();
    $db->exec("DROP DATABASE $name");
    $db->exec("DROP USER '$name'@'localhost'");
    foreach([$stateFile,$site.'/migrate.php',$cms==='modx'?$site.'/core/config/config.inc.php':$site.'/core/config/database/connections/default.php'] as $f)if(is_file($f))unlink($f);
    echo 'Removed '.$cms.' database and throwaway account'.PHP_EOL;
    exit;
}
if($cmd==='install'){
    ensure(!$pd->query('SHOW TABLES')->fetchColumn(),'database not empty');
    if($cms==='modx'){
        $config=$site.'/setup/config.xml';
        $s=str_replace('\\','/',$site);
        $xml=simplexml_load_file($site.'/setup/config.dist.new.xml');
        foreach(['database_server'=>$host,'database'=>$name,'database_user'=>$name,'database_password'=>$pw,
            'database_connection_charset'=>'utf8mb4','database_charset'=>'utf8mb4','database_collation'=>'utf8mb4_unicode_ci',
            'table_prefix'=>'me_','http_host'=>'127.0.0.1:'.$port,'cmsadmin'=>'labadmin','cmspassword'=>$admin,
            'cmsadminemail'=>'labadmin@example.org','core_path'=>$s.'/core/','context_mgr_path'=>$s.'/manager/',
            'context_mgr_url'=>'/manager/','context_connectors_path'=>$s.'/connectors/','context_connectors_url'=>'/connectors/',
            'context_web_path'=>$s.'/','context_web_url'=>'/','remove_setup_directory'=>'0'] as $k=>$v)$xml->$k=$v;
        ensure($xml->asXML($config),'modx config');
        $args=[PHP_BINARY,'-d','memory_limit=512M','index.php','--installmode=new'];
        $cwd=$site.'/setup';
    }else{
        $args=[PHP_BINARY,'-d','memory_limit=512M','cli-install.php','--typeInstall=1','--databaseType=mysql','--databaseServer='.$host,
            '--database='.$name,'--databaseUser='.$name,'--databasePassword='.$pw,'--tablePrefix=me_','--cmsAdmin=labadmin',
            '--cmsAdminEmail=labadmin@example.org','--cmsPassword='.$admin,'--language=en','--removeInstall=n','--skipComposer=y'];
        $cwd=$site.'/install';
    }
    try{
        $proc=proc_open($args,[['pipe','r'],['pipe','w'],['redirect',1]],$pipes,$cwd);
        fclose($pipes[0]);$result=stream_get_contents($pipes[1]);fclose($pipes[1]);$code=proc_close($proc);
        echo str_replace([$pw,$admin,$name],['***','***','test_db'],substr($result,-1200)),PHP_EOL;
        ensure($code===0 && (int)$pd->query("SELECT COUNT(*) FROM me_users")->fetchColumn()>0,'installer failed');
    }finally{if(isset($config)&&is_file($config))unlink($config);}
    exit;
}
if($cmd==='inspect'){
    echo $pd->query("SELECT COUNT(*) FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE()")->fetchColumn()," tables\n";
    foreach(['users','user_attributes','site_content','document_groups'] as $table){
        echo $table,' ',$pd->query("SELECT COUNT(*) FROM me_$table")->fetchColumn()," rows\n";
        foreach($pd->query("DESCRIBE me_$table") as $f)if($f['Null']==='NO'&&$f['Default']===null)echo 'required ',$f['Field'],' ';
        echo "\n";
    }
    exit;
}
if($cmd==='seed')require __DIR__.'/seed.php';
elseif(in_array($cmd,["export","verify","privacy"],true))require __DIR__."/export.php";
else throw new RuntimeException('Unknown command');
