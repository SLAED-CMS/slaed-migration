<?php
// CLI only. Clone table definitions, never live personal data. One random DB per run.
if(PHP_SAPI!=='cli')exit;
$home=str_replace('\\','/',getenv('SLAED_ROOT') ?: throw new RuntimeException('Set SLAED_ROOT to an isolated local installation'));
$base=dirname(__DIR__);
$site=$argv[1]??'';$op=$argv[2]??'init';$port=(int)($argv[3]??18930);
if(!preg_match('/^[a-z0-9]{1,16}$/D',$site)||$port<18930||$port>18999)exit(1);
$root="$base/runtime/target-$site";
$d=(require "$home/config/db.php")['db'];
$p=new PDO("mysql:host=".$d['host'].";charset=utf8mb4",$d['uname'],$d['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pr=$d['prefix'].'_';
if(!preg_match('/^[a-z0-9_]+$/iD',$pr))exit(2);
if($op==='init'){
 if(file_exists($root))throw new Exception('Use a new test name or resume');
 foreach(['config','storage/backup','storage/cache','storage/logs','uploads/node/news','uploads/node/content','public','sessions'] as $s)mkdir("$root/$s",0700,true);
 $name='slaedbench_'.bin2hex(random_bytes(6));
 $p->exec("CREATE DATABASE $name CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
 file_put_contents("$root/db.id",$name);
 $p->exec("USE $name");
 foreach(['admins','users','users_temp','routes','node_types','categories','nodes','node_categories','node_assets','node_relations','comment'] as $t){
  $t=$pr.$t;$def=$p->query("SHOW CREATE TABLE ".$d['name'].".$t")->fetch()[1];
  $p->exec(preg_replace('/ AUTO_INCREMENT=\d+/','',$def));
 }
 $p->exec("INSERT INTO {$pr}node_types SELECT * FROM ".$d['name'].".{$pr}node_types WHERE name IN ('news','content')");
 $homePHP=var_export($home,true);
 file_put_contents("$root/config/db.php",'<?php $c=require '.$homePHP.'."/config/db.php"; $c["db"]["name"]="'.$name.'"; return $c;');
 file_put_contents("$root/config/local.php",'<?php $local=require '.$homePHP.'."/config/local.php";
 $cfg=&$local["_config"];
 $cfg["homeurl"]="http://127.0.0.1:'.$port.'";
 $cfg["db"]=(require __DIR__."/db.php")["db"];
 $cfg["security"]["login"]=$cfg["security"]["password"]=$cfg["security"]["admin_ip"]="";
 $cfg["security"]["log"]=$cfg["security"]["error"]=0;
 $cfg["security"]["secret"]="'.bin2hex(random_bytes(32)).'";
 $cfg["forcehost"]=$cfg["forcessl"]=0;
 return $local;');
 foreach(['core','admin','lang'] as $dir){
   $from="$home/$dir";
   foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from,FilesystemIterator::SKIP_DOTS)) as $f){
     if($f->getExtension()!=='php'||$f->isLink())continue;
     $out=$root.'/'.$dir.'/'.substr($f->getPathname(),strlen($from)+1);
     if(!is_dir(dirname($out)))mkdir(dirname($out),0700,true);
     copy($f->getPathname(),$out);
   }
 }
 file_put_contents("$root/public/index.php",'<?php exit;');
 copy("$base/../dist/migrate.php","$root/public/migrate.php");
 $conf=(require "$root/config/local.php")['_config'];
 $hash=password_hash(bin2hex(random_bytes(26)),PASSWORD_BCRYPT);
 $p->prepare("INSERT INTO {$pr}admins(id,name,password,super,modules,ip) VALUES (1,'demo',?,1,'','127.0.0.1')")->execute([$hash]);
 session_save_path("$root/sessions");session_start();
 $_SESSION[$conf['admin_c']]=base64_encode("1:demo:$hash");
 $_SESSION[$conf['admin_c'].'-time']=time();
 file_put_contents("$root/session.id",session_id());
 file_put_contents("$root/port",$port);
 echo "isolated $site\n";exit;
}
$name=trim(file_get_contents("$root/db.id"));
if(!preg_match('/^slaedbench_[a-f0-9]{12}$/D',$name)||$d['name']===$name)throw new Exception('Unsafe database');
$p->exec("USE $name");
if($op==='drop'){
 if(!is_file("$root/session.id")||$p->query("SELECT name FROM {$pr}admins WHERE id=1")->fetchColumn()!=='demo')exit(4);
 $p->exec("DROP DATABASE $name");unlink("$root/session.id");unlink("$root/db.id");exit;
}
require __DIR__.'/../validators/target.php';
