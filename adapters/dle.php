<?php
namespace SlaedMove;

function dleOpen(): array {
    global $config, $is_logged, $member_id, $dle_login_hash, $db;
    if (empty($is_logged) || (int)($member_id['user_group']??0)!==1 || empty($member_id['user_id']) || empty($dle_login_hash)) {
        fail(tr('loginDle'),403);
    }
    if ((int)$config['version_id']!==21 || !preg_match('/^\w+$/D',PREFIX) || !preg_match('/^\w+$/D',USERPREFIX)) fail(tr('sourceVersion'));
    $guest = $db->super_query('SELECT allow_cats FROM '.USERPREFIX.'_usergroups WHERE id=5');
    if (!isset($guest['allow_cats']) || empty($config['http_home_url'])) fail(tr('read'));
    $home = rtrim($config['http_home_url'],'/');
    if (!preg_match('~^https?://~i',$home)) $home = siteRoot();
    return ['version'=>$config['version_id'],'home'=>$home,'key'=>$dle_login_hash.'|'.$member_id['user_id'],
        'media'=>ROOT_DIR.'/uploads','folder'=>'uploads','guest'=>$guest['allow_cats']];
}

function dleQuery(string $sql): array {
    global $db;
    $result = $db->super_query($sql,true);
    checkImport(is_array($result),tr('read'));
    return $result;
}

function dleBatch(string $mode,int $last,int &$total): array {
    global $sourceInfo;
    $home = $sourceInfo['home'];
    $p = PREFIX.'_';
    $u = USERPREFIX.'_';
    $allow = $sourceInfo['guest'];
    $acl = $allow==='all' ? '' : ' AND c.id IN (0,'.implode(',',array_map('intval',explode(',',$allow))).')';
    $now = "'".date('Y-m-d H:i:s')."'";
    // Keep ACL lookups correlated. Materializing all visible posts for every
    // comment batch makes a large export quadratic on MariaDB.
    $posts = "FROM {$p}post n JOIN {$p}post_extras x ON x.news_id=n.id WHERE n.approve=1 AND n.date<=$now
        AND x.need_pass=0 AND x.access='' AND x.allowed_country='' AND x.not_allowed_country=''
        AND n.short_story NOT LIKE '%[hide%' AND n.full_story NOT LIKE '%[hide%'
        AND n.short_story NOT LIKE '%[group%' AND n.full_story NOT LIKE '%[group%'
        AND (SELECT 1 FROM {$p}post_extras_cats k WHERE k.news_id=n.id
            AND (SELECT 1 FROM {$p}category c WHERE c.id=k.cat_id AND c.active=1 $acl LIMIT 1) IS NULL LIMIT 1) IS NULL";
    if ($acl!=='') $posts .= " AND EXISTS (SELECT 1 FROM {$p}category c WHERE c.active=1 $acl AND FIND_IN_SET(c.id,n.category))";
    $pages = "FROM {$p}static WHERE grouplevel='all' AND password='' AND template NOT LIKE '%[hide%' AND template NOT LIKE '%[group%'";
    $tagMap = "SELECT MIN(t.id) id,t.tag title FROM {$p}tags t WHERE t.news_id IN (SELECT n.id $posts) GROUP BY t.tag";
    if ($mode==='start') {
        $row = dleQuery("SELECT (SELECT COUNT(*) FROM {$p}post) - (SELECT COUNT(*) $posts)
            + (SELECT COUNT(*) FROM {$p}static) - (SELECT COUNT(*) $pages) excluded")[0];
        return records($mode,[manifest((int)$row['excluded'])],0,false);
    }
    $comments = "FROM {$p}comments d WHERE d.id>$last AND (SELECT 1 $posts AND n.id=d.post_id LIMIT 1)=1
        AND text NOT LIKE '%[hide%' AND text NOT LIKE '%[group%'";
    $queries = [
        'user'=>"SELECT user_id id,name login,email,reg_date stamp FROM {$u}users WHERE user_id>$last AND banned='' AND restricted=0",
        'cat'=>"SELECT c.id,c.name title,c.alt_name slug,c.parentid parent,c.fulldescr intro FROM {$p}category c WHERE c.id>$last AND c.active=1 $acl",
        'tag'=>"SELECT id,title,title slug,0 parent,'' intro FROM ($tagMap) t WHERE id>$last",
        'post'=>"SELECT n.id,x.user_id author,n.date stamp,n.title,n.short_story intro,n.full_story body,n.alt_name slug,n.category,n.fixed sticky,n.allow_comm $posts AND n.id>$last",
        'page'=>"SELECT id,name slug,descr title,template body,date stamp $pages AND id>$last",
        'comment'=>"SELECT id,post_id*2 post,parent,IF(is_register,user_id,0) author,autor guest,text body,date stamp,approve approved $comments"
    ];
    // Keep responses small while amortizing CMS startup on short articles.
    // Measure before fetching text so large bodies do not fill PHP memory.
    $sizes = [
        'post'=>"SELECT n.id,LENGTH(n.short_story)+LENGTH(n.full_story) bytes $posts AND n.id>$last",
        'page'=>"SELECT id,LENGTH(template) bytes $pages AND id>$last",
        'comment'=>"SELECT id,LENGTH(text) bytes $comments"
    ];
    $limit = ['user'=>400,'tag'=>1000][$mode]??40;
    if (isset($sizes[$mode])) {
        $max = $mode==='comment'?200:100;
        $limit = $bytes = 0;
        foreach (dleQuery($sizes[$mode]." ORDER BY 1 LIMIT $max") as $entry) {
            $bytes += (int)$entry['bytes'];
            if ($limit && $bytes>1048576) break;
            ++$limit;
        }
        if (!$limit) return records($mode,[],$last,false);
    }
    $rows = dleQuery($queries[$mode]." ORDER BY 1 LIMIT $limit");
    $photos = $out = [];
    if ($mode==='post' && $rows) {
        $ids=implode(',',array_map('intval',array_column($rows,'id')));
        foreach (dleQuery("SELECT DISTINCT a.news_id,
            (SELECT MIN(t.id) FROM {$p}tags t WHERE t.tag=a.tag AND t.news_id IN (SELECT n.id $posts)) id
            FROM {$p}tags a WHERE a.news_id IN ($ids)") as $tag) {
            if ($tag['id']!==null) $tags[$tag['news_id']][]=(int)$tag['id'];
        }
    }
    $more = count($rows)===$limit;
    foreach ($rows as $item) {
        $id = $last = (int)$item['id'];
        if (isset($item['stamp'])) $item['stamp'] = stamp($item['stamp']);
        if ($mode==='post' || $mode==='page') {
            $item['id'] = $id*2+(int)($mode==='page');
            $item['type'] = $mode;
            $item['url'] = $mode==='post'?$home.'/?newsid='.$id:$home.'/index.php?do=static&page='.rawurlencode($item['slug']);
            if ($mode==='post') {
                $item['tags'] = $tags[$id]??[];
                $item['cats'] = array_values(array_filter(array_map('intval',explode(',',$item['category']))));
                $item['discussion'] = $item['allow_comm']?'open':'closed';
                unset($item['category'],$item['allow_comm']);
            }
            $item['body'] = str_replace(['{THEME}/','{image-1}'],['',''],(string)$item['body']);
            $item = article($item,'',$photos);
        } elseif ($mode==='cat') $item['url']=$home.'/index.php?do=cat&category='.rawurlencode($item['slug']);
        elseif ($mode==='tag') $item['url']=$home.'/tags/'.rawurlencode($item['slug']).'/';
        $out[]=$item;
        if ($photos && array_sum(array_column(array_column($photos,1),'size'))>=6291456) {
            $more = true;
            break;
        }
    }
    return records($mode,$out,$last,$more,$photos);
}
