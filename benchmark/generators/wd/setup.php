<?php
if(PHP_SAPI!=='cli')exit;
$bench=dirname(__DIR__,2);$rt=$bench.'/runtime/wd';
if(!chdir($rt))exit(1);
$d=(require (getenv('SLAED_DB_CONFIG') ?: throw new RuntimeException('Set SLAED_DB_CONFIG to a local test configuration')))['db'];
$p=new PDO("mysql:host=".$d['host'].";charset=utf8mb4",$d['uname'],$d['pass']);
if($argv[1]==='create'){
 if(is_file('wd.json'))throw new RuntimeException('Already exists');
 $id='wd'.bin2hex(random_bytes(5));
 $pw='Qa7'.bin2hex(random_bytes(13));$host=$d['host'];
 file_put_contents('wd.json',json_encode(compact('id','pw','host')));
 $p->exec("CREATE USER '$id'@'localhost' IDENTIFIED BY '$pw'");
 foreach(['wp','dle'] as $s){
  $p->exec("CREATE DATABASE {$id}_$s CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
  $p->exec("GRANT ALL ON `{$id}\\_$s`.* TO '$id'@'localhost'");
 }
 echo 'created ', $id;
 exit;
}
$c=json_decode(file_get_contents('wd.json'));
$id=$c->id;
if(!preg_match('/^wd[a-f0-9]{10}$/D',$id))exit(2);
if($argv[1]==='clean'){
 if(($argv[2]??'')!==$id)exit(3);
 foreach(['wp'=>'wp_posts','dle'=>'dle_post'] as $s=>$table){
 if(!$p->query("SELECT COUNT(*) FROM information_schema.tables WHERE TABLE_SCHEMA='{$id}_$s' AND TABLE_NAME='$table'")->fetchColumn())exit(4);
 }
 foreach(['wp','dle'] as $s)$p->exec("DROP DATABASE {$id}_$s");
 $p->exec("DROP USER '$id'@'localhost'");
 echo "dropped isolated schemas";
 exit;
}
if($argv[1]==='wordpress'){
 if(is_file('wp/public/wp-config.php'))throw new RuntimeException('Only a clean WordPress tree may be used');
 $head= <<<'CFG'
<?php
$cfg=json_decode(file_get_contents(__DIR__.'/../wd.json'));
define('DB_HOST',$cfg->host);
define('DB_NAME',$cfg->id.'_wp');
define('DB_USER',$cfg->id);
define('DB_PASSWORD',$cfg->pw);
define('DB_CHARSET','utf8mb4');
define('DB_COLLATE','');
define('DISABLE_WP_CRON',true);
define('WP_HTTP_BLOCK_EXTERNAL',true);
define('DISALLOW_FILE_MODS',true);
define('WP_ENVIRONMENT_TYPE','local');
$table_prefix='wp_';
foreach(['AUTH','SECURE_AUTH','LOGGED_IN','NONCE'] as $key){
 foreach(['_KEY','_SALT'] as $k)define($key.$k,hash_hmac('sha256',$key.$k,$cfg->pw));
}
unset($cfg);
if (!defined('ABSPATH'))define('ABSPATH',__DIR__.'/public/');
require_once ABSPATH.'wp-settings.php';
CFG;
 file_put_contents('wp/wp-config.php',$head);
 $_SERVER['HTTP_HOST']='127.0.0.1:18920';$_SERVER['SERVER_PROTOCOL']='HTTP/1.1';$_SERVER['REQUEST_URI']='/';$_SERVER['SCRIPT_NAME']='/index.php';
 define('WP_INSTALLING',true);define('WP_ADMIN',true);
 require 'wp/wp-config.php';
 require_once ABSPATH.'wp-admin/includes/upgrade.php';
 add_filter('pre_wp_mail','__return_true');
 if(is_blog_installed())throw new RuntimeException('Already installed');
 $res=wp_install('WordPress benchmark','labadmin','labadmin@example.org',false,'',$c->pw);
 echo $wp_version,' id=',(int)$res['user_id'];
}
