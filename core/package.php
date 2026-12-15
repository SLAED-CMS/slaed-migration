<?php
namespace SlaedMove;

const FORMAT = 'SLAED-MIGRATION-1';
const SOURCES = ['wordpress'=>'WordPress','joomla'=>'Joomla','drupal'=>'Drupal','dle'=>'DataLife Engine',
    'bitrix'=>'1C-Bitrix','modx'=>'MODX Revolution','typo3'=>'TYPO3','evo'=>'Evolution CMS',
    'october'=>'October CMS','instant'=>'InstantCMS','tilda'=>'Tilda','wix'=>'Wix','ucoz'=>'uCoz',
    'wxr'=>'WordPress XML (WXR)','squarespace'=>'Squarespace'];
const HOSTED = ['bitrix','modx','typo3','evo','october','instant'];

class MigrationError extends \RuntimeException {}

function toolVersion(): string {
    return '2.0.0-beta.4';
}

function sourceId(): string {
    global $wmCms,$job;
    return $job['cms'] ?? $wmCms ?? '';
}

function sourceLabel(): string {
    return SOURCES[sourceId()] ?? 'CMS';
}

function detectSite(string $root): string {
    $markers = [
        'wordpress'=>['wp-load.php','wp-includes/version.php'],
        'joomla'=>['configuration.php','includes/framework.php','libraries/src/Factory.php'],
        'drupal'=>['autoload.php','core/lib/Drupal.php','core/lib/Drupal/Core/DrupalKernel.php'],
        'dle'=>['engine/init.php','engine/data/config.php','engine/data/dbconfig.php','engine/classes/plugins.class.php'],
        'bitrix'=>['index.php','bitrix/.settings.php','bitrix/modules/main/include/prolog_before.php'],
        'modx'=>['index.php','core/config/config.inc.php','core/docs/version.inc.php'],
        'typo3'=>['index.php',is_file($root.'/typo3conf/system/settings.php')?'typo3conf/system/settings.php':'../config/system/settings.php'],
        'evo'=>['index.php','core/config/database/connections/default.php'],
        'instant'=>['index.php','system/config/config.php','bootstrap.php'],
        'october'=>['index.php',is_file($root.'/.env')?'.env':'../.env',is_dir($root.'/modules/cms')?'modules/cms/ServiceProvider.php':'../modules/cms/ServiceProvider.php'],
        'slaed'=>['../core/gate.php','../core/system.php','../config/db.php','index.php']
    ];
    $matches = [];
    foreach ($markers as $id=>$list) {
        foreach ($list as $file) if (!is_file($root.'/'.$file)) continue 2;
        $matches[$id] = SOURCES[$id] ?? 'SLAED CMS';
    }
    if (!$matches) fail(tr('location'));
    if (count($matches)===1) return array_key_first($matches);
    $selected = $_GET['cms'] ?? '';
    if (is_string($selected) && isset($matches[$selected])) return $selected;
    $GLOBALS['chooseCms'] = $matches;
    fail(tr('chooseSite'));
}

function manifest(int $excluded): array {
    global $sourceInfo;
    return ['id'=>1,'format'=>FORMAT,'source'=>sourceId(),'version'=>(string)$sourceInfo['version'],
        'home'=>rtrim($sourceInfo['home'],'/'),'php'=>PHP_VERSION,'excluded'=>$excluded,'created'=>gmdate('c')];
}

function stamp($date): string {
    if (!$date || strpos((string)$date,'0000-')===0) return '1970-01-01 00:00:00';
    return gmdate('Y-m-d H:i:s',is_numeric($date) ? (int)$date : (int)strtotime($date));
}

function exportPage(): void {
    global $sourceInfo;
    checkImport(PHP_INT_SIZE>=8, tr('bits'));
    $cursor = (string)filter_input(INPUT_POST,'cursor');
    $chain = str_repeat('0',64);
    $mode = 'start';
    $last = $count = $total = 0;
    $key = hash_hmac('sha256',FORMAT.'|'.sourceId().'|'.$sourceInfo['home'],$sourceInfo['key']);
    if (isset($sourceInfo['pick'])) $key=hash_hmac('sha256',encode([$sourceInfo['pick'],$sourceInfo['profiles']]),$key);
    if ($cursor !== '') {
        [$value,$mac] = array_pad(explode('.',$cursor,2),2,'');
        checkImport(hash_equals(hash_hmac('sha256',$value,$key),$mac),tr('restart'));
        [$mode,$last,$chain,$count,$total] = json_decode(base64_decode($value,true),true,8,JSON_THROW_ON_ERROR);
    }
    $stages = ['start','user','cat','tag','post','page','comment','photo','end'];
    if (sourceId()!=='dle') $stages = array_values(array_diff($stages,['page']));
    if (sourceId()!=='wordpress') $stages = array_values(array_diff($stages,['photo']));
    $batch = __NAMESPACE__.'\\'.sourceId().'Batch';
    [$rows,$at,$more] = $batch($mode,$last,$total);
    checkImport(!$more || $at>$last,tr('read'));
    $out = [];
    foreach ($rows as [$type,$item,$file]) {
        $line = encode([$type,(int)$item['id'],$item])."\n";
        checkImport(strlen($line)<=16777216,tr('long'));
        $chain = hash('sha256',$chain.$line);
        $out[] = [$line,$file];
        ++$count;
    }
    if (!$more) {
        $mode = $stages[array_search($mode,$stages,true)+1];
        $at = 0;
    }
    $value = base64_encode(encode([$mode,$at,$chain,$count,$total]));
    header('Content-Type: application/octet-stream');
    header('X-WM-Cursor: '.($mode==='end'?'done':$value.'.'.hash_hmac('sha256',$value,$key)));
    header('X-WM-Stage: '.$mode);
    header('X-WM-Count: '.$count);
    header('X-WM-Total: '.$total);
    foreach ($out as [$line,$file]) {
        echo $line;
        if ($file!=='') readfile($file);
    }
    if ($mode==='end') echo encode(['end',$count,$chain])."\n";
}

// Only images in the public media directory can be included. No URL is fetched.
function picture(string $src, array &$photos): int {
    global $sourceInfo;
    $src = trim(html_entity_decode($src,ENT_QUOTES|ENT_HTML5,'UTF-8'));
    if ($src==='' || strpos($src,"\0")!==false || strpos($src,'\\')!==false || strpos($src,'//')===0) return 0;
    $home = rtrim($sourceInfo['home'],'/');
    $url = parse_url($src);
    if (!$url || (isset($url['host']) && strcasecmp($url['host'],parse_url($home,PHP_URL_HOST)))) return 0;
    $path = rawurldecode($url['path'] ?? '');
    $base = rtrim((string)parse_url($home,PHP_URL_PATH),'/');
    if (strpos($path,'/')!==0) $path = $base.'/'.preg_replace('~^\./~','',$path);
    $prefix = $base.'/'.$sourceInfo['folder'].'/';
    if (strpos($path,$prefix)!==0 || strpos($path,"\0")!==false || preg_match('~(?:^|/)\.\.?(?:/|$)|\\\\~',$path)) return 0;
    $root = realpath($sourceInfo['media']);
    $file = $root ? realpath($root.'/'.substr($path,strlen($prefix))) : false;
    $public = $home.substr($path,strlen($base));
    $id = (int)hexdec(substr(hash('sha256',$public),0,13)) ?: 1;
    if (isset($photos[$id])) return $id;
    $record = ['id'=>$id,'url'=>$public,'size'=>0];
    $valid = $file && strpos($file,$root.DIRECTORY_SEPARATOR)===0 && is_file($file) && is_readable($file);
    $info = $valid ? @getimagesize($file) : false;
    if ($info && in_array($info['mime'],['image/png','image/jpeg','image/webp','image/avif','image/gif'],true)) {
        $record['size'] = filesize($file);
        $record['hash'] = hash_file('sha256',$file);
    } else $file = '';
    $photos[$id] = ['photo',$record,$file];
    return $id;
}

function article(array $item, string $cover, array &$photos): array {
    global $sourceInfo;
    $item += ['type'=>'post','author'=>0,'parent'=>0,'slug'=>'','body'=>'','intro'=>'','cats'=>[],'tags'=>[],
        'modified'=>$item['stamp'],'discussion'=>'closed','sticky'=>false];
    $item['cover'] = picture($cover,$photos);
    foreach (['intro','body'] as $name) {
        $item[$name] = preg_replace_callback('~(<img\b[^>]*?\bsrc\s*=\s*)(["\'])([^"\']+)\2~i',static function($m) use (&$photos) {
            $id = picture($m[3],$photos);
            if (!$id) return $m[0];
            return $m[1].'"'.htmlspecialchars($photos[$id][1]['url'],ENT_QUOTES,'UTF-8').'"';
        },(string)$item[$name]);
    }
    return $item;
}

// A page may contain filtered rows. Advance the source cursor even when none were public.
function records(string $mode,array $items, int $last, bool $more, array $photos=[]): array {
    $rows = [];
    foreach ($items as $item) $rows[] = [$mode==='page'?'post':$mode,$item,''];
    return [array_merge($rows,array_values($photos)),$last,$more];
}function siteRoot(): string {
    $host = $_SERVER['HTTP_HOST'] ?? '';
    checkImport((bool)preg_match('/^[a-z0-9.\[\]:_-]+$/iD',$host),tr('location'));
    return ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off')?'https':'http').'://'.$host.rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME'])),'/');
}

