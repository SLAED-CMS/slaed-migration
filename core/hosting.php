<?php
namespace SlaedMove;

// A root file proves control of the hosting account without accepting database credentials over HTTP.
// Only the digest is ever visible in the filesystem. Knowing the filename does not grant access.
function hostingProof(): string {
    $name='slaed_proof_'.substr(hash('sha256',__FILE__),0,12);
    $secret=$_COOKIE[$name]??'';
    $get=($_SERVER['REQUEST_METHOD']??'')==='GET';
    if (!is_string($secret) || !preg_match('/^[a-f0-9]{64}$/D',$secret)) {
        if (!$get) fail(tr('session'),403);
        $secret=bin2hex(random_bytes(32));
        setcookie($name,$secret,['path'=>$_SERVER['SCRIPT_NAME'],'httponly'=>true,'samesite'=>'Strict',
            'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off']);
    }
    $marker='slaed-'.substr(hash('sha256',__FILE__.'|'.$secret),0,32).'.txt';
    $file=__DIR__.'/'.$marker;
    if (!is_file($file) || is_link($file) || filemtime($file)<time()-28800 || filesize($file)>8) {
        if (!$get) fail(tr('session'),403);
        $GLOBALS['proofFile']=$marker;
        fail(tr('proof'),403);
    }
    return $secret;
}

function sourceEnv(string $file): array {
    $result=[];
    if (!is_file($file)) return $result;
    foreach (file($file,FILE_IGNORE_NEW_LINES) as $line) {
        if (!preg_match('/^\s*(?:export\s+)?(DB_[A-Z_]+)\s*=\s*(.*)$/D',$line,$m)) continue;
        $value=trim($m[2]);
        if (preg_match('~^(["\x27])(.*)\1\s*(?:#.*)?$~D',$value,$v)) $value=$v[2];
        else $value=preg_replace('/\s+#.*$/','',$value);
        $result[$m[1]]=$value;
    }
    return $result;
}

function sourceConfig(string $id): array {
    $root=__DIR__;
    if ($id==='modx') {
        require $root.'/core/config/config.inc.php';
        $ver=require $root.'/core/docs/version.inc.php';
        return [$database_server,$dbase,$database_user,$database_password,$table_prefix,'assets',$ver['full_version']??''];
    }
    if ($id==='bitrix') {
        $d=(require $root.'/bitrix/.settings.php')['connections']['value']['default'];
        return [$d['host'],$d['database'],$d['login'],$d['password'],'b_','upload',''];
    }
    if ($id==='typo3') {
        $file=$root.'/typo3conf/system/settings.php';
        $d=(require (is_file($file)?$file:dirname($root).'/config/system/settings.php'))['DB']['Connections']['Default'];
        if (!in_array($d['driver']??'',['mysqli','pdo_mysql'],true)) throw new MigrationError(tr('sourceVersion'));
        return [$d['host'],$d['dbname'],$d['user'],$d['password'],'','fileadmin','',$d['port']??''];
    }
    if ($id==='instant') {
        $d=require $root.'/system/config/config.php';
        return [$d['db_host'],$d['db_base'],$d['db_user'],$d['db_pass'],$d['db_prefix'],'upload',''];
    }
    if ($id==='evo') {
        // Read literal defaults from the installer template. Never evaluate .env or arbitrary expressions.
        $cfg=file_get_contents($root.'/core/config/database/connections/default.php');
        $env=sourceEnv($root.'/core/custom/.env')+sourceEnv($root.'/.env');
        preg_match_all('~\benv\(\s*[\x27"](DB_[A-Z_]+)[\x27"]\s*,\s*\x27((?:\\\\.|[^\x27\\\\])*)\x27\s*\)~',$cfg,$matches,PREG_SET_ORDER);
        foreach ($matches as $v) $env+=[$v[1]=>str_replace(["\\'","\\\\"],["'","\\"],$v[2])];
    } else {
        $env=sourceEnv(is_file($root.'/.env')?$root.'/.env':dirname($root).'/.env');
    }
    if (!in_array($env['DB_CONNECTION']??$env['DB_TYPE']??'mysql',['mysql','mariadb'],true)) throw new MigrationError(tr('sourceVersion'));
    return [$env['DB_HOST']??'localhost',$env['DB_DATABASE'],$env['DB_USERNAME'],$env['DB_PASSWORD']??'',
        $env['DB_PREFIX']??'',$id==='evo'?'assets':'storage/app/media','',$env['DB_PORT']??''];
}

function sourceQuery(string $query,array $params=[]): array {
    global $sourceInfo;
    $q=$sourceInfo['db']->prepare(str_replace('#__',$sourceInfo['prefix'],$query));
    $q->execute($params);
    return $q->fetchAll(\PDO::FETCH_ASSOC);
}

function hostingOpen(string $id): array {
    global $sourceInfo;
    $key=hostingProof();
    $home=siteRoot();
    if (($_SERVER['REQUEST_METHOD']??'')==='POST' && !hash_equals(hash_hmac('sha256','slaed-migrate|'.$id.'|'.$home,$key),(string)filter_input(INPUT_POST,'token'))) fail(tr('session'),403);
    $cfg=sourceConfig($id);
    [$host,$name,$user,$password,$prefix,$folder,$version]=$cfg;
    $port=$cfg[7]??'';
    if (preg_match('/^([^:]+):(\d+)$/D',(string)$host,$v)) { $host=$v[1]; $port=$v[2]; }
    if (!$host || !$user || !$name || !preg_match('/^[a-z0-9_]*$/iD',$prefix) || preg_match('/[;\x00]/',$host.$name)
        || ($port!=='' && !ctype_digit((string)$port))) fail(tr('sourceVersion'));
    $dsn='mysql:host='.$host.';dbname='.$name.';charset=utf8mb4'.($port?';port='.$port:'');
    $db=new \PDO($dsn,$user,$password,[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION,\PDO::ATTR_EMULATE_PREPARES=>false]);
    $sourceInfo=compact('db','prefix','home','key','version','folder')+['media'=>__DIR__.'/'.$folder];
    $choices=[];
    if ($id==='bitrix') {
        $choices=array_column(sourceQuery("SELECT i.ID id,i.NAME label FROM #__iblock i JOIN #__iblock_group g
            ON g.IBLOCK_ID=i.ID AND g.GROUP_ID=2 AND g.PERMISSION IN ('R','U','W','X')
            WHERE i.ACTIVE='Y' AND COALESCE(i.RIGHTS_MODE,'S')='S' ORDER BY i.ID"),'label','id');
    } elseif ($id==='typo3') {
        $choices=array_column(sourceQuery('SELECT uid,title FROM pages WHERE pid=0 AND doktype=1 AND '.typoVisible().' ORDER BY uid'),'title','uid');
    } elseif ($id==='instant') {
        $choices=array_column(sourceQuery("SELECT name,title FROM #__content_types WHERE name IN ('news','articles','pages') AND is_enabled=1"),'title','name');
    }
    $pick=[];
    if (in_array($id,['bitrix','typo3','instant'],true)) {
        if (!$choices) fail(tr('noScopes'));
        $pick=array_keys(array_intersect_key($choices,array_flip(explode(',',(string)filter_input(INPUT_POST,'scope')))));
        if (($_SERVER['REQUEST_METHOD']??'')==='POST' && !$pick) fail(tr('noScopes'));
    }
    $profiles=in_array($id,['bitrix','modx','instant','typo3','evo'],true) && filter_input(INPUT_POST,'profiles')==='1';
    return $sourceInfo+compact('choices','pick','profiles');
}

// All queries are fixed by the adapter. Only whitelisted section IDs or type names enter SQL.
function sourceBatch(string $mode,int $last,array $queries,callable $map): array {
    global $sourceInfo;
    if ($mode==='start') {
        $excluded=(int)(sourceQuery($queries['excluded'])[0]['n']??0);
        return records('start',[manifest($excluded)],0,false);
    }
    if (!isset($queries[$mode]) || ($mode==='user' && !$sourceInfo['profiles'])) return records($mode,[],0,false);
    $limit=$mode==='post'?10:40;
    $rows=sourceQuery($queries[$mode]." ORDER BY 1 LIMIT $limit");
    $items=$photos=[];
    foreach ($rows as $item) {
        $last=(int)$item['id'];
        if ($mode==='user') {
            $item['stamp']=stamp($item['stamp']??0);
            $item['login']=(string)$item['login'];
            $item['email']=(string)$item['email'];
        } else {
            $item=$map($item,$mode);
            if (!$item) continue;
            foreach (['title','intro','slug'] as $field) $item[$field]=(string)($item[$field]??'');
            $item['parent']=(int)($item['parent']??0);
            if ($mode==='post') {
                $item['stamp']=stamp($item['stamp']);
                $item['modified']=empty($item['modified'])?$item['stamp']:stamp($item['modified']);
                $item['author']=$sourceInfo['profiles']?(int)($item['author']??0):0;
                $cover=$item['image']??'';
                unset($item['image']);
                $item=article($item,$cover,$photos);
            }
        }
        $items[]=$item;
    }
    return records($mode,$items,$last,count($rows)===$limit,$photos);
}

function textOrHtml($value,$type): string {
    return strtolower((string)$type)==='html'?(string)$value:nl2br(htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'));
}
