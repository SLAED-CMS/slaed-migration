<?php
// Test the installed account module's recovery routines without sending email.
if(PHP_SAPI!=='cli')exit;
$site=$argv[1]??'browser';
if(!preg_match('/^[a-z0-9]{1,16}$/D',$site))exit(1);
$base=dirname(__DIR__);
$root=str_replace('\\','/',"$base/runtime/target-$site");
$home=str_replace('\\','/',getenv('SLAED_ROOT') ?: throw new RuntimeException('Set SLAED_ROOT to an isolated local installation'));
$name=trim(file_get_contents("$root/db.id"));
if(!preg_match('/^slaedbench_[a-f0-9]{12}$/D',$name)||$name===(require "$home/config/db.php")['db']['name'])exit(2);
define('BASE_DIR',$root);define('ADMIN_FILE',true);define('PUBLIC_DIR',"$root/public");
session_save_path("$root/sessions");
$_SERVER+=['REQUEST_METHOD'=>'GET','REMOTE_ADDR'=>'127.0.0.1','HTTP_HOST'=>'127.0.0.1:'.file_get_contents("$root/port"),'REQUEST_URI'=>'/migrate.php'];
$sgtime=microtime(true);
require "$root/core/gate.php";
require "$root/core/system.php";
$pdo=$db->sqlconnid;
if($pdo->query("SELECT DATABASE()")->fetchColumn()!==$name)throw new Exception('Wrong DB');
// Include only these function definitions. Loading the entire controller would render a page.
$module=file_get_contents("$home/modules/account/index.php");
$src="<?php\n";
foreach(['getPassCode','getPassMatch','getPassUser'] as $fn){
 if(!preg_match('/^function '.$fn.'\([^\n]+?\{.*?^}/ms',$module,$m))throw new Exception($fn);
 $src.=$m[0]."\n";
}
file_put_contents("$root/recovery-functions.php",$src);
require "$root/recovery-functions.php";
$checks=[];
function ok(bool $v,string $test):void{global $checks;if(!$v)throw new Exception($test);$checks[]=$test;}
$pdo->beginTransaction();
try{
 $table=PREFIX_DB.'_users';
 [$email,$marker]=$pdo->query("SELECT email,password FROM $table WHERE email='demo@example.org'")->fetch(PDO::FETCH_NUM);
 ok(str_starts_with($marker,'!slaed-reset!')&&getPassMatch($marker,$marker)===''&&getPassMatch('demo',$marker)==='','login denied until reset');
 $code=getPassCode($email,$marker);
 ok(count(getPassUser($email,$code))===3,'current recovery code');
 ok(!getPassUser($email,'invalid')&&!getPassUser($email,getPassCode($email,$marker,2)),'invalid and expired recovery codes');
 $pw=bin2hex(random_bytes(10));$hash=getPassHash($pw);
 $pdo->prepare("UPDATE $table SET password=? WHERE email=?")->execute([$hash,$email]);
 ok(!getPassUser($email,$code),'code invalid after reset');
 ok(getPassMatch($pw,$hash)===$pw&&getPassMatch($marker,$hash)==='','new password accepted');
}finally{$pdo->rollBack();}
file_put_contents("$base/reports/recovery.json",json_encode(['module'=>hash('sha256',$module),'checks'=>$checks,'mailSent'=>false],JSON_PRETTY_PRINT));
echo count($checks)," passed\n";