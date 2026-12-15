<?php
namespace SlaedMove;

# All table and column names come from the installed site or fixed lists
function sql(string $query, array $params = []): \PDOStatement {
    global $dest;
    // Reuse native statements only within the current request. All callers consume
    // the previous result before executing the same statement again.
    static $prepared = [];
    $stmt = $prepared[$query] ??= $dest->prepare($query);
    $stmt->execute($params);
    return $stmt;
}

# Identify the only staging table this script is allowed to manage
function existsStage(): bool {
    $mark = sql('SELECT TABLE_COMMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [STAGE])->fetchColumn();
    checkImport($mark === false || $mark === FORMAT, tr('table'));
    return $mark !== false;
}

# The wizard owns one private upload, never a path provided by the browser
function packagePath(array $job): string {
    checkImport(preg_match('/^[a-f0-9]{32}$/D', $job['key']) === 1, tr('job'));
    return BACKUP_DIR.'/wp-'.$job['key'].'.part';
}

# A completed source cannot be applied twice, even if a new export has different timestamps
function receiptPath(string $home): string {
    global $conf;
    $key = strtolower(preg_replace('~^https?://~i', '', rtrim($home, '/')));
    return BASE_DIR.'/storage/wp-move-'.hash('sha256', $conf['db']['name'].'|'.PREFIX_DB.'|'.$key).'.json';
}

# Validate prerequisites before asking the operator to upload a large file
function prepareTarget(): void {
    global $conf;
    checkImport(PHP_VERSION_ID >= 80400 && class_exists(Dom\HTMLDocument::class) && extension_loaded('mbstring'), tr('php'));
    checkImport(str_starts_with(SL_VERSION, '8.') && preg_match('/^[a-zA-Z0-9_]{1,48}$/D', PREFIX_DB), tr('version'));
    checkImport(is_dir(BACKUP_DIR) && is_writable(BACKUP_DIR) && is_writable(BASE_DIR.'/storage'), tr('storage'));
    $map = sql('SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach (['users','users_temp','routes','node_types','nodes','node_categories','categories','node_assets','comment'] as $name) {
        checkImport(($map[PREFIX_DB.'_'.$name] ?? '') === 'InnoDB', tr('engine', $name));
    }
    $types = sql('SELECT name, version FROM '.PREFIX_DB.'_node_types WHERE active=1')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach (['news','content'] as $mod) {
        $type = $conf['node']['types'][$mod] ?? [];
        checkImport(isset($types[$mod]) && (int)$types[$mod] === ($type['version'] ?? 0), tr('type', $mod));
        checkImport(is_dir(NODE_DIR.'/'.$mod) && is_writable(NODE_DIR.'/'.$mod), tr('folder', $mod));
    }
    checkImport(isset($conf['node']['types']['news']['assets']['cover']), tr('cover'));
}

# Keep the checkpoint in the same InnoDB transaction as the rows created in that request
function saveJob(array $job): void {
    sql("UPDATE ".STAGE." SET payload=? WHERE kind='job' AND wid=0", [encode($job)]);
}

# Return only progress, never source rows, emails, credentials or paths
function statusReply(array $job): void {
    header('Content-Type: application/json; charset=utf-8');
    // Store warning codes, render them in the language of the current request.
    foreach ($job['warnings'] ?? [] as $i => $warning) {
        if (is_array($warning)) $job['warnings'][$i] = tr($warning[0], ...$warning[1]);
    }
    if (isset($job['started'])) $job['seconds'] = max(0, ($job['finished'] ?? time()) - $job['started']);
    if (in_array($job['phase'], ['ready','upload','idle'],true)) $job['free'] = availableBytes(BACKUP_DIR);
    if ($job['phase'] === 'upload') {
        $limit = 2097152;
        foreach (['upload_max_filesize','post_max_size'] as $setting) {
            $bytes = ini_parse_quantity((string)ini_get($setting));
            if ($bytes > 0) $limit = min($limit, $setting === 'post_max_size' ? max(1,$bytes-8192) : $bytes);
        }
        $job['chunkSize'] = $limit;
    }
    if ($job['phase'] === 'ready') {
        $job['mediaFree'] = array_map(static fn($mod) => availableBytes(NODE_DIR.'/'.$mod), ['news','content']);
    }
    echo encode(array_intersect_key($job, array_flip(['cms','label','fingerprint','phase','stats','pos','size','home','done','total','warnings','flags','reason','key','version','php','seconds','finished','free','mediaFree','mediaBytes','errors','chunkSize'])));
}

# Begin with an empty private work area. No application row is changed by a preview
function startJob(): array {
    $size = (int)getVar('post', 'bytes', 'num', 0);
    checkImport($size > 0 && PHP_INT_SIZE >= 8, tr('bits'));
    $free = availableBytes(BACKUP_DIR);
    checkImport($free === null || $free > $size, tr('lowSpace'));
    $fingerprint = (string)filter_input(INPUT_POST,'fingerprint');
    checkImport((bool)preg_match('/^[a-f0-9]{64}$/D',$fingerprint),tr('file'));
    $job = ['fingerprint'=>$fingerprint,'key'=>bin2hex(random_bytes(16)), 'size'=>$size, 'pos'=>0, 'phase'=>'upload', 'stats'=>[], 'count'=>0, 'chain'=>str_repeat('0',64), 'warnings'=>[]];
    sql('CREATE TABLE '.STAGE.' (kind VARCHAR(12) CHARACTER SET ascii NOT NULL, wid BIGINT UNSIGNED NOT NULL,
        payload LONGTEXT NOT NULL, dest BIGINT UNSIGNED NOT NULL DEFAULT 0, target VARCHAR(512) NOT NULL DEFAULT \'\',
        urlkey CHAR(64) CHARACTER SET ascii NOT NULL DEFAULT \'\', PRIMARY KEY(kind,wid), KEY urlkey(urlkey))
        ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT=\'SLAED-MIGRATION-1\'');
    sql('INSERT INTO '.STAGE." (kind,wid,payload) VALUES ('job',0,?)", [encode($job)]);
    return $job;
}

# Replay a lost response at its original byte position instead of appending the same chunk twice
function uploadPart(array &$job): void {
    $start = (int)getVar('post', 'offset', 'num', -1);
    $file = $_FILES['part'] ?? [];
    checkImport($job['phase'] === 'upload' && $start === $job['pos'], tr('offset'));
    checkImport(($file['error'] ?? -1) === UPLOAD_ERR_OK && is_uploaded_file($file['tmp_name']), tr('chunk'));
    $len = filesize($file['tmp_name']);
    checkImport($len > 0 && $len <= 2097152 && $start+$len <= $job['size'], tr('length'));
    $out = fopen(packagePath($job), 'c+b');
    checkImport($out && fstat($out)['size'] >= $start && fseek($out, $start) === 0, tr('resumeFail'));
    $n = stream_copy_to_stream(fopen($file['tmp_name'], 'rb'), $out);
    checkImport($n === $len && ftruncate($out, $start+$len) && fflush($out), tr('disk'));
    fclose($out);
    $job['pos'] += $len;
    if ($job['pos'] === $job['size']) {
        $job['phase'] = 'scan';
        $job['pos'] = 0;
    }
}

# Normalise source links without trusting a link as a filesystem path or fetching remote URLs
function linkKey(string $url): string {
    $parts = parse_url($url);
    $path = rtrim(rawurldecode($parts['path'] ?? ''), '/');
    return hash('sha256', $path.(isset($parts['query']) ? '?'.$parts['query'] : ''));
}

# Bound the warning list for large sites
function warnJob(string $key, ...$args): void {
    global $job;
    $job['stats']['warnings'] = ($job['stats']['warnings'] ?? 0)+1;
    if (count($job['warnings']) < 12) $job['warnings'][] = [$key, $args];
    if ($key === 'rename' || $key === 'skipUser') $job['flags'][$key] = true;
}

# Never take ownership of an account matched only by login or email
function accountTaken(string $field, string $value): bool {
    $table = PREFIX_DB.'_users';
    return (bool)sql("SELECT id FROM $table WHERE $field=? UNION ALL SELECT id FROM ".$table."_temp WHERE $field=? LIMIT 1", [$value,$value])->fetchColumn();
}

# Names are bounded by the login form in bytes and by the database's own collation
function loginName(string $login, int $id): string {
    $stem = substr(preg_replace('/[^a-zA-Z0-9_-]+/', '-', $login), 0, 25) ?: 'cms'.$id;
    $name = $stem;
    for ($i=1; accountTaken('name', $name); $i++) {
        $tail = '-cms'.$id.($i > 1 ? '-'.$i : '');
        $name = substr($stem, 0, 25-strlen($tail)).$tail;
    }
    return $name;
}

# Read a bounded number of lines, hash binary spans directly from disk and index byte offsets
function scanPage(array &$job): void {
    global $wmStep;
    $in = fopen(packagePath($job), 'rb');
    checkImport($in && fseek($in, $job['pos']) === 0, tr('access'));
    $until = microtime(true)+1.4;
    $values = [];
    $bytes = 0;
    $flush = static function () use (&$values, &$bytes): void {
        if (!$values) return;
        $groups = array_fill(0, intdiv(count($values),4), '(?,?,?,?)');
        sql('INSERT INTO '.STAGE.' (kind,wid,payload,urlkey) VALUES '.implode(',', $groups), $values);
        $values = [];
        $bytes = 0;
    };
    for ($i=0; $i<300 && microtime(true)<$until; $i++) {

        $line = fgets($in, 65537);
        while ($line !== false && !str_ends_with($line, "\n") && strlen($line)<16777216) {
            $more = fgets($in, min(65536, 16777216-strlen($line))+1);
            if ($more === false) break;
            $line .= $more;
        }
        checkImport($line !== false && str_ends_with($line, "\n"), tr('line'));
        try {
            $row = json_decode($line, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new MigrationError(tr('record'), 0, $error);
        }
        checkImport(is_array($row) && count($row) === 3 && is_int($row[1]) && $row[1] > 0, tr('record'));
        [$kind,$id,$data] = $row;
        if ($kind === 'end') {
            checkImport($id === $job['count'] && $job['chain'] === $data && ftell($in) === $job['size'], tr('hash'));
            checkImport(($job['stats']['post'] ?? 0)+($job['stats']['page'] ?? 0)>0, tr('empty'));
            $job['phase'] = imported($job['home']) ? 'duplicate' : 'ready';
            $job['done'] = 0;
            $job['pos'] = $job['size'];
            break;
        }
        checkImport(is_array($data) && (int)($data['id'] ?? 0) === $id, tr('id'));
        $job['chain'] = hash('sha256', $job['chain'].$line);
        $job['count']++;
        if ($job['count'] === 1) {
            checkImport($kind === 'start' && in_array($data['format'] ?? '', ['SLAED-WP-1', FORMAT], true) && preg_match('~^https?://~i', $data['home']), tr('file'));
            $cms = $data['format'] === 'SLAED-WP-1' ? 'wordpress' : ($data['source'] ?? '');
            checkImport(is_string($cms) && isset(SOURCES[$cms]),tr('file'));
            $job['cms'] = $cms;
            $job['label'] = SOURCES[$cms];
            $data['version'] = $data['version'] ?? $data['wp'] ?? '';
            $job['home'] = $data['home'];
            foreach (['version','php'] as $name) {
                if (is_string($data[$name] ?? null) && preg_match('/^[0-9][a-zA-Z0-9.+_-]{0,40}$/D', $data[$name])) $job[$name] = $data[$name];
            }
            $job['stats']['excluded'] = (int)$data['excluded'];
            $job['pos'] = ftell($in);
            continue;
        }
        checkImport(in_array($kind, ['post','photo','user','cat','tag','comment'], true), tr('kind'));
        $key = $kind;
        if ($kind === 'photo') {
            $data['offset'] = ftell($in);
            $size = $data['size'];
            checkImport(is_int($size) && $size >= 0 && $size <= $job['size']-$data['offset'], tr('size'));
            if ($size) {
                $job['mediaBytes'] = ($job['mediaBytes'] ?? 0) + $size;
                $hash = hash_init('sha256');
                checkImport(hash_update_stream($hash, $in, $size) === $size && hash_final($hash) === $data['hash'], tr('broken', $id));
            } else {
                warnJob('noImage', $id);
            }
            if (($job['cms'] ?? 'wordpress') !== 'wordpress') {
                $flush(); // repeated photos must see preceding rows of this batch
                $prior = sql("SELECT payload FROM ".STAGE." WHERE kind='photo' AND wid=?",[$id])->fetchColumn();
                if ($prior !== false) {
                    $prev=json_decode($prior,true,32,JSON_THROW_ON_ERROR);
                    checkImport($prev['url']===$data['url'] && ($prev['hash']??'')===($data['hash']??''),tr('broken',$id));
                    $job['pos']=ftell($in);
                    continue;
                }
            }
        } elseif ($kind === 'user') {
            $email = trim($data['email']);
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || accountTaken('email', $email)) {
                $data['skip'] = true;
                warnJob('skipUser', $id);
            } else {
                $data['skip'] = false;
                $name = loginName($data['login'], $id);
                if ($name !== $data['login']) warnJob('rename', $id, $name);
            }
        } elseif ($kind === 'post') {
            checkImport(in_array($data['type'], ['post','page'], true) && is_array($data['cats']) && is_array($data['tags']), tr('badPost'));
            $key = $data['type'];
            if (mb_strlen($data['title'])>100) warnJob('shorten', $id);
        } elseif ($kind === 'comment' && !$data['approved']) {
            $key = 'pending';
        }
        $job['stats'][$key] = ($job['stats'][$key] ?? 0)+1;
        $url = $data['url'] ?? '';
        if ($kind === 'photo') $url = explode('?', $url)[0];
        $payload = encode($data);
        if ($bytes+strlen($payload)>262144) $flush();
        array_push($values, $kind, $id, $payload, $url ? linkKey($url) : '');
        $bytes += strlen($payload);
        if (count($values)>=256 || $bytes>=262144) $flush();
        $job['pos'] = ftell($in);
    }
    $flush();
    fclose($in);
}

# Resolve a small mapping without loading the complete site into memory
function mapping(string $kind, int $id): array {
    if (!$id) return [];
    return sql('SELECT dest,target FROM '.STAGE.' WHERE kind=? AND wid=?', [$kind,$id])->fetch(PDO::FETCH_ASSOC) ?: [];
}

# Scope the lookup by kind, so an attachment URL is never treated as a post
function resolveLink(string $url): string {
    global $job;
    $host = parse_url($url, PHP_URL_HOST);
    if ($host && strcasecmp($host, parse_url($job['home'], PHP_URL_HOST))) return '';
    $path = sql('SELECT target FROM '.STAGE." WHERE urlkey=? AND kind IN ('cat','tag','post') LIMIT 1", [linkKey($url)])->fetchColumn();
    if ($path) return $path;
    parse_str((string)parse_url($url, PHP_URL_QUERY), $args);
    $cms = $job['cms'] ?? 'wordpress';
    if ($cms==='drupal' && preg_match('~/node/([1-9][0-9]*)/?$~D',(string)parse_url($url,PHP_URL_PATH),$m)) return mapping('post',(int)$m[1])['target'] ?? '';
    if ($cms==='joomla' && ($args['option']??'')==='com_content' && in_array($args['view']??'',['article','category'],true) && is_string($args['id']??null) && ctype_digit($args['id'])) return mapping($args['view']==='article'?'post':'cat',(int)$args['id'])['target'] ?? '';
    if ($cms==='dle' && isset($args['newsid']) && is_string($args['newsid']) && ctype_digit($args['newsid'])) return mapping('post',2*(int)$args['newsid'])['target'] ?? '';
    if (in_array($cms,['modx','evo','typo3'],true) && is_string($args['id']??null) && ctype_digit($args['id'])
        && in_array(basename((string)parse_url($url,PHP_URL_PATH)),['','index.php'],true)) return mapping('post',(int)$args['id'])['target']??'';
    if (!in_array($cms,['wordpress','wxr'],true)) return '';
    foreach (['page_id'=>'post','p'=>'post','cat'=>'cat'] as $key=>$kind) {
        if (isset($args[$key]) && is_string($args[$key]) && ctype_digit($args[$key])) return mapping($kind,(int)$args[$key])['target'] ?? '';
    }
    return '';
}

# Read the image from the verified package by offset. Only a content hash enters the target path
function stagedImage(string $url, string $mod, int $id=0): array {
    global $job, $conf, $wmStep;
    if ($id) {
        $row = sql('SELECT payload FROM '.STAGE." WHERE kind='photo' AND wid=?", [$id])->fetchColumn();
    } else {
        $url = explode('?', $url)[0];
        $original = preg_replace('/-\d+x\d+(?=\.[a-z0-9]+$)/i', '', $url);
        $row = sql('SELECT payload FROM '.STAGE." WHERE kind='photo' AND urlkey IN (?,?) LIMIT 1", [linkKey($url),linkKey($original)])->fetchColumn();
    }
    $data = $row ? json_decode($row, true, 16, JSON_THROW_ON_ERROR) : [];
    // Check an absolute image URL against its own attachment, including CDN hosts.
    $host = $id ? null : parse_url($url, PHP_URL_HOST);
    $mediaHost = parse_url((string)($data['url'] ?? ''), PHP_URL_HOST);
    if (empty($data['size']) || ($host && strcasecmp($host, (string)($mediaHost ?: parse_url($job['home'], PHP_URL_HOST))))) {
        warnJob('absent', $wmStep[1]);
        return [];
    }
    $size = $data['size'];
    [$allow, , $limit, $width, $height] = explode('|', $conf['uploads'][$mod]);
    $in = fopen(packagePath($job), 'rb');
    checkImport($in && fseek($in, $data['offset']) === 0, tr('imageRead'));
    $head = fread($in, min(1048576, $size));
    set_error_handler(static fn(): bool => true);
    try {
        $info = getimagesizefromstring($head);
    } finally {
        restore_error_handler();
    }
    $ext = $info ? image_type_to_extension($info[2], false) : '';
    if ($ext === 'jpeg' && !in_array('jpeg', explode(',', $allow), true)) $ext = 'jpg';
    if (!$info || !in_array($ext, ['gif','jpg','jpeg','png','webp','avif'], true) || !in_array($ext, explode(',', $allow), true)
        || ($limit && $size>$limit) || ($width && $info[0]>$width) || ($height && $info[1]>$height)) {
        warnJob('limits', $wmStep[1], $data['id']);
        return [];
    }
    $name = ($job['cms']==='wordpress'?'wp-':'cms-').$data['hash'].'.'.$ext;
    $out = NODE_DIR.'/'.$mod.'/'.$name;
    if (!is_file($out)) {
        $free = availableBytes(NODE_DIR.'/'.$mod);
        checkImport($free === null || $free > $size, tr('lowSpace'));
        $tmp = $out.'.'.$job['key'].'.tmp';
        $handle = fopen($tmp, 'wb');
        checkImport($handle && fseek($in, $data['offset']) === 0, tr('attachments'));
        $len = stream_copy_to_stream($in, $handle, $size);
        fclose($handle);
        if ($len !== $size || hash_file('sha256', $tmp) !== $data['hash'] || !rename($tmp, $out)) {
            if (is_file($tmp)) unlink($tmp);
            throw new MigrationError(tr('saveImage'));
        }
    }
    fclose($in);
    checkImport(hash_file('sha256', $out) === $data['hash'], tr('conflict'));
    // A picture used in several articles is one imported source image.
    sql('UPDATE '.STAGE." SET dest=1 WHERE kind='photo' AND wid=? AND dest=0", [$data['id']]);
    return ['src'=>$name, 'mime'=>$info['mime'], 'width'=>$info[0], 'height'=>$info[1], 'size'=>$size];
}

# Insert one entity or resolve its dependencies in a later pass, including parents with higher source IDs
function transferRow(string $phase, int $id, array $data, int $local): array {
    global $job, $stats;
    $pre = PREFIX_DB.'_';
    if ($phase === 'user') {
        $email = trim($data['email']);
        if ($data['skip'] || accountTaken('email', $email)) return [0, getLabel($data['login'],25)];
        $name = loginName($data['login'], $id);
        // Unique non-hash: neither password_verify nor the legacy MD5 branch can accept it.
        // SLAED binds the one-time recovery token to this value until the user resets it.
        $uid = addRecord('users', ['name'=>$name,'email'=>$email,'regdate'=>safeDate($data['stamp']), 'password'=>'!slaed-reset!'.bin2hex(random_bytes(32)),
            'sig'=>'','block'=>'','warnings'=>'','field'=>'','newslet'=>0,'psmail'=>0,'fsmail'=>0]);
        addAddress('user', $uid, 'users', $name);
        return [$uid, $name];
    }
    if ($phase === 'cat' || $phase === 'tag') {
        if ($phase === 'tag' && empty($job['group'])) {
            $job['group'] = addRecord('categories', ['modul'=>'news','title'=>siteTagTitle(),'intro'=>'','ordern'=>++$job['order'],'status'=>1]);
            addAddress('cat', $job['group'], 'news', 'import-tags');
        }
        $cid = addRecord('categories', ['modul'=>'news','title'=>getLabel($data['title'],100) ?: sourceLabel().' '.$id,'intro'=>getSourceText($data['intro']),
            'ordern'=>++$job['order'], 'parent'=>$phase === 'tag' ? $job['group'] : 0, 'status'=>1]);
        return [$cid,addAddress('cat', $cid, 'news', ($phase === 'tag' ? 'tag-' : '').$data['slug'])];
    }
    if ($phase === 'parents') {
        if ($data['parent']) {
            $pid = mapping('cat', $data['parent'])['dest'] ?? 0;
            if ($pid && $pid !== $local) sql("UPDATE {$pre}categories SET parent=? WHERE id=?", [$pid,$local]);
        }
        return [];
    }
    if ($phase === 'replies') {
        if ($data['parent'] && $local) {
            $pid = mapping('comment', $data['parent'])['dest'] ?? 0;
            if ($pid && $pid !== $local) sql("UPDATE {$pre}comment c JOIN {$pre}comment p ON p.cid=c.cid AND p.modul=c.modul SET c.pid=p.id WHERE c.id=? AND p.id=?", [$local,$pid]);
        }
        return [];
    }
    if ($phase === 'comment') {
        $post = mapping('post', $data['post']);
        checkImport(!empty($post['dest']), tr('orphan', $id));
        $author = mapping('user', $data['author']);
        $date = safeDate($data['stamp']);
        $show = (int)($data['approved'] == 1);
        if ($show && !empty($job['stats']['held']) && mapping('hold', $data['post'])) {
            $show = 0;
            $job['stats']['comment']--;
            $job['stats']['pending'] = ($job['stats']['pending'] ?? 0)+1;
        }
        $mod = sql("SELECT t.name FROM {$pre}nodes n JOIN {$pre}node_types t ON t.id=n.tid WHERE n.id=?", [$post['dest']])->fetchColumn();
        $cid = addRecord('comment', ['cid'=>$post['dest'],'modul'=>$mod,'uid'=>$author['dest'] ?? 0,'name'=>$author['target'] ?? getLabel($data['guest'],25),
            'time'=>$date,'status'=>$show,'shown'=>$show ? $date : null,'body'=>getSourceText($data['body'])]);
        if ($show) sql("UPDATE {$pre}nodes SET comnum=comnum+1 WHERE id=?", [$post['dest']]);
        return [$cid,''];
    }
    $news = $data['type'] === 'post';
    $mod = $news ? 'news' : 'content';
    $title = getLabel($data['title'],100) ?: sourceLabel().' '.$id;
    if ($phase === 'post') {
        $cats = [];
        if ($news) {
            foreach (['cat'=>'cats','tag'=>'tags'] as $kind=>$list) {
                foreach ($data[$list] as $term) {
                    $cid = mapping($kind, $term)['dest'] ?? 0;
                    if ($cid) $cats[$cid] = $cid;
                }
            }
        }
        $author = mapping('user', $data['author']);
        $date = safeDate($data['stamp']);
        $nid = addRecord('nodes', ['tid'=>$job['types'][$mod], 'uid'=>$author['dest'] ?? 0,'aname'=>empty($author['dest']) ? ($author['target'] ?? getLabel((string)($data['byline']??''),25)) : '',
            'title'=>$title, 'intro'=>'', 'body'=>'', 'field'=>'{}', 'cid'=>array_shift($cats) ?? 0, 'status'=>0, 'home'=>(int)$news,
            'comon'=>(int)($data['discussion'] === 'open'), 'pinned'=>(int)($news && $data['sticky']), 'created'=>$date,'updated'=>safeDate($data['modified']),'published'=>$date]);
        foreach ($cats as $extra) addRecord('node_categories', ['nid'=>$nid,'cid'=>$extra]);
        return [$nid, addAddress('node',$nid,$mod,$data['slug'] ?: $title)];
    }
    $intro = getSourceText($data['intro'], $mod);
    $body = getSourceText($data['body'], $mod);
    if ($intro === '' && str_contains($body, "\n\n")) [$intro,$body] = explode("\n\n",$body,2);
    elseif ($intro === '' && strlen($body)<65536) [$intro,$body] = [$body,''];
    elseif ($intro !== '' && ($body === $intro || str_starts_with($body, $intro."\n\n"))) $body = ltrim(substr($body,strlen($intro)));
    $pic = [];
    if ($data['cover']) {
        $pic = stagedImage('', $mod, $data['cover']);
        if ($pic && $news) {
            addRecord('node_assets', $pic+['nid'=>$local,'kind'=>'image','role'=>'cover','name'=>$pic['src'],'title'=>$title,'intro'=>'']);
        } elseif ($pic && !str_contains($body.$intro,$pic['src'])) {
            $body = trim(getAttachment($pic['src'],$title).$body);
        }
    }
    // An unsupported embed may be the entire article. Preserve its ID and
    // relationships for manual editing, but never publish an empty conversion.
    // A generated parent link alone is not source content.
    if (!$pic && !preg_match('/[^\\s\\p{Z}\\p{Cf}]/u', $intro.$body)) {
        sql("INSERT INTO ".STAGE." (kind,wid,dest,payload) VALUES ('hold',?,?,'{}')", [$id,$local]);
        $job['stats']['held'] = ($job['stats']['held'] ?? 0)+1;
        warnJob('heldItem', $id, $local);
    }
    if (!$news && $data['parent']) {
        $parent = mapping('post',$data['parent']);
        if ($parent) {
            $label = sql("SELECT title FROM {$pre}nodes WHERE id=?", [$parent['dest']])->fetchColumn();
            $body .= "\n\n[".filterLiteral(html_entity_decode($label, ENT_QUOTES)).']('.$parent['target'].')';
        }
    }
    if (strlen($intro)>65535) {
        $body = $intro."\n\n".$body;
        $intro = '';
    }
    checkImport(strlen($body)<=16777215, tr('long'));
    sql("UPDATE {$pre}nodes SET intro=?,body=? WHERE id=? AND status=0", [$intro,$body,$local]);
    return [];
}

# WordPress imports can contain a zero registration or modification date
function safeDate(string $value): string {
    return !$value || str_starts_with($value,'0000-') ? date('Y-m-d H:i:s') : getLocalDate($value);
}

# Keep the job cursor, all inserted IDs and the source mapping together
function applyPage(array &$job): void {
    global $apply, $stats, $route, $db, $wmStep;
    $apply = true;
    $GLOBALS['stats'] = &$job['written'];
    $route = new \Route($db);
    $steps = ['user'=>'user','cat'=>'cat','parents'=>'cat','tag'=>'tag','post'=>'post','body'=>'post','comment'=>'comment','replies'=>'comment'];
    $phase = $job['phase'];
    checkImport(isset($steps[$phase]), tr('changed'));
    $kind = $steps[$phase];
    $until = microtime(true)+1.4;
    for ($i=0; $i<100 && microtime(true)<$until; $i++) {
        $row = sql('SELECT wid,payload,dest FROM '.STAGE.' WHERE kind=? AND wid>? ORDER BY wid LIMIT 1', [$kind,$job['last']])->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $job['last'] = 0;
            $job['phase'] = array_keys($steps)[array_search($phase,array_keys($steps),true)+1] ?? 'publish';
            break;
        }
        $id = (int)$row['wid'];

        $wmStep = [$phase, $id];
        $result = transferRow($phase,$id,json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR),$row['dest']);
        if ($result) sql('UPDATE '.STAGE.' SET dest=?, target=? WHERE kind=? AND wid=?', [$result[0],$result[1],$kind,$id]);
        $job['last'] = $id;
        $job['done']++;
    }
    $job['stats']['created'] = $job['written']['users'] ?? 0;
    $job['stats']['covers'] = $job['written']['node_assets'] ?? 0;
}

# Only this job's drafts become public, and only after the last batch is complete
function publishJob(array &$job): void {
    $expected = ($job['stats']['post'] ?? 0)+($job['stats']['page'] ?? 0);
    $held = $job['stats']['held'] ?? 0;
    $expected -= $held;
    $sql = 'UPDATE '.PREFIX_DB.'_nodes n INNER JOIN '.STAGE." s ON s.dest=n.id AND s.kind='post'";
    if ($held) $sql .= ' LEFT JOIN '.STAGE." h ON h.kind='hold' AND h.wid=s.wid";
    $sql .= " SET n.status=2 WHERE n.status=0".($held ? ' AND h.wid IS NULL' : '');
    checkImport(sql($sql)->rowCount() === $expected, tr('drafts'));
    $job['phase'] = 'finalize';
}

# A small permanent receipt survives disposal of the staging data
function finalizeJob(array &$job): void {
    $path = receiptPath($job['home']);
    $job['finished'] = time();
    $s = &$job['stats'];
    $s['pictures'] = (int)sql('SELECT COUNT(*) FROM '.STAGE." WHERE kind='photo' AND dest=1")->fetchColumn();
    $s['profileSkip'] = max(0, ($s['user'] ?? 0) - ($s['created'] ?? 0));
    $s['imageSkip'] = max(0, ($s['photo'] ?? 0) - $s['pictures']);
    $s['omitted'] = max(0, $s['excluded'] ?? 0) + $s['profileSkip'] + $s['imageSkip'];
    $s['moved'] = 0;
    foreach (['post','page','cat','tag','comment','pending','created','pictures'] as $key) $s['moved'] += $s[$key] ?? 0;
    $s['errors'] = $job['errors'] ?? 0;
    $json = encode(['home'=>$job['home'],'source'=>$job['cms'] ?? 'wordpress','stats'=>$job['stats'],'hash'=>$job['chain'],'created'=>gmdate('c',$job['finished']),
        'started'=>$job['started'] ?? null, 'version'=>toolVersion()]);
    if (!is_file($path)) {
        $tmp = $path.'.tmp';
        checkImport(file_put_contents($tmp,$json,LOCK_EX) === strlen($json) && rename($tmp,$path), tr('receipt'));
    }
    deleteCategoryMap('news');
    deleteNodeCountMap('content');
    $job['phase'] = 'done';
}

# Export public URL pairs only, without account data or source markup
function downloadMap(): void {
    global $conf, $job;
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="slaed-urls.csv"');
    $out = fopen('php://output', 'wb');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['kind','source_id','source_url','slaed_id','destination_url'], ';', '"', '');
    $base = rtrim($conf['homeurl'],'/');
    foreach (['cat','tag','post'] as $kind) {
        $last = 0;
        $visible = $kind === 'post' && !empty($job['stats']['held'])
            ? " AND NOT EXISTS (SELECT 1 FROM ".STAGE." h WHERE h.kind='hold' AND h.wid=s.wid)" : '';
        do {
            $stmt = sql('SELECT wid,dest,target,payload FROM '.STAGE.' s WHERE kind=? AND wid>?'.$visible.' ORDER BY wid LIMIT 10', [$kind,$last]);
            $n = 0;
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $last = (int)$row['wid'];
                $data = json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR);
                $url = $data['url'] ?? '';
                if (!preg_match('~^https?://[^\x00-\x20]+$~iD',$url)) $url = '';
                $path = substr($row['target'],strlen(HOME_PATH));
                fputcsv($out, [$data['type'] ?? $kind,$last,$url,(int)$row['dest'],$base.'/'.$path], ';', '"', '');
                $n++;
            }
        } while ($n === 10);
    }
    fclose($out);
}

# Recognise receipts produced by either entry mode of this file
function imported(string $home): bool {
    if (is_file(receiptPath($home))) return true;
    $files = array_merge(glob(BASE_DIR.'/storage/wp-import-*.json') ?: [], glob(BASE_DIR.'/storage/wp-import-*.json.pending') ?: []);
    foreach ($files as $file) {
        $in = fopen($file,'rb');
        if (!$in) continue;
        $first = fread($in,8192);
        fclose($in);
        if (preg_match('~^\s*\{\s*"home"\s*:\s*("[^"]+")~',$first,$found)) {
            $oldHome = json_decode($found[1],true);
            if (is_string($oldHome) && receiptPath($oldHome) === receiptPath($home)) {
                checkImport(!str_ends_with($file,'.pending'), tr('checkCommit'));
                return true;
            }
        }
    }
    return false;
}

# Both entry points must serialize writes to the same target, including creation of the staging table.
function migrationLock(): string {
    global $conf;
    return 'wpmove-'.substr(hash('sha256',$conf['db']['name'].'|'.PREFIX_DB),0,44);
}

# Serialise requests from multiple tabs, reject stale client keys and checkpoint after every short request
function processJob(): void {
    global $db, $dest, $job, $wmStep, $conf;
    $dest = $db->sqlconnid;
    define(__NAMESPACE__.'\STAGE', PREFIX_DB.'_wpmove');
    $op = getVar('post','op','var','');
    $wmStep = $op;
    checkImport(preg_match('/^[a-zA-Z0-9_]{1,48}$/D',PREFIX_DB) === 1,tr('prefix'));
    $lock = migrationLock();
    checkImport((int)sql('SELECT GET_LOCK(?, 2)',[$lock])->fetchColumn() === 1, tr('busy'));
    try {
        $exists = existsStage();
        if (!$exists) {
            prepareTarget();
            checkImport($op === 'status' || $op === 'begin',tr('reload'));
            statusReply($op === 'begin' ? startJob() : ['phase'=>'idle']);
            return;
        }
        $raw = sql('SELECT payload FROM '.STAGE." WHERE kind='job' AND wid=0")->fetchColumn();
        checkImport($raw !== false, tr('corrupt'));
        $job = json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        if ($op === 'status') {
            statusReply($job);
            return;
        }
        checkImport(hash_equals($job['key'],(string)getVar('post','job','var','')), tr('reload'));
        $phase = $job['phase'];
        $wmStep = $phase;
        if ($op === 'report' && $phase === 'done') {
            downloadMap();
            return;
        }
        if ($op === 'clear') {
            checkImport(in_array($phase,['upload','scan','ready','duplicate','done'],true), tr('locked'));
            $path = packagePath($job);
            if (is_file($path)) checkImport(unlink($path), tr('permissions'));
            sql('DROP TABLE '.STAGE);
            statusReply(['phase'=>'idle']);
            return;
        }
        $dest->beginTransaction();
        if ($op === 'chunk') {
            uploadPart($job);
        } elseif ($op === 'apply' && $phase === 'ready') {
            checkImport(getVar('post','confirm','var') === 'backup' && !imported($job['home']), tr('backup'));
            prepareTarget();
            $job['types'] = sql('SELECT name,id FROM '.PREFIX_DB.'_node_types WHERE active=1')->fetchAll(PDO::FETCH_KEY_PAIR);
            $job['order'] = (int)sql('SELECT COALESCE(MAX(ordern),0) FROM '.PREFIX_DB."_categories WHERE modul='news'")->fetchColumn();
            $job['written'] = [];
            $job['last'] = 0;
            $job['total'] = (int)sql('SELECT SUM(CASE WHEN kind IN (\'post\',\'comment\',\'cat\') THEN 2 ELSE 1 END) FROM '.STAGE." WHERE kind NOT IN ('job','photo')")->fetchColumn();
            $job['started'] = time();
            $job['phase'] = 'user';
        } elseif ($op === 'next') {
            if ($phase === 'scan') scanPage($job);
            elseif ($phase === 'publish') publishJob($job);
            elseif ($phase === 'finalize') finalizeJob($job);
            else applyPage($job);
        } else {
            throw new MigrationError(tr('state'));
        }
        saveJob($job);
        $dest->commit();
        statusReply($job);
    } catch (Throwable $e) {
        // Count failed batches without saving the uncommitted changes or their payload.
        if ($dest->inTransaction()) {
            $dest->rollBack();
            if (isset($raw, $phase) && $op === 'next' && $phase !== 'scan' && !in_array($phase,['ready','done','duplicate','upload'],true)) {
                $saved = json_decode($raw,true,32,JSON_THROW_ON_ERROR);
                $saved['errors'] = ($saved['errors'] ?? 0) + 1;
                saveJob($saved);
            }
        }
        throw $e;
    } finally {
        if ($dest->inTransaction()) $dest->rollBack();
        sql('SELECT RELEASE_LOCK(?)',[$lock]);
    }
}
function addRecord(string $table, array $row): int {
    global $dest, $apply, $stats;
    if ($table === 'categories') {
        $row += ['pview' => '0|0', 'pread' => '0|0', 'ppost' => '1|0', 'preply' => '1|0', 'pedit' => '3|0', 'pdelete' => '3|0', 'pmod' => '3|0'];
    }
    $stats[$table] = ($stats[$table] ?? 0) + 1;
    $cols = array_keys($row);
    $sql = 'INSERT INTO '.PREFIX_DB.'_'.$table.' ('.implode(', ', $cols).') VALUES (:'.implode(', :', $cols).')';
    sql($sql, $row);
    return (int)$dest->lastInsertId();
}

# Keep the real collision suffix chosen by SLAED when rebuilding links
function addAddress(string $kind, int $id, string $mod, string $slug): string {
    global $apply, $route;
    $path = $route->addRoute($kind, $id, $mod, $slug);
    checkImport($path !== '', tr('route', $kind, $id));
    return HOME_PATH.$path;
}

# Dates in the source are read from UTC columns, including registration
function getLocalDate(string $value): string {
    checkImport($value !== '' && !str_starts_with($value, '0000-'), tr('date'));
    return (new DateTimeImmutable($value, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
}
