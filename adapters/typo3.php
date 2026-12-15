<?php
namespace SlaedMove;

function typoVisible(): string {
    return "deleted=0 AND hidden=0 AND t3ver_wsid=0 AND t3ver_state=0 AND sys_language_uid=0
        AND starttime<=UNIX_TIMESTAMP() AND (endtime=0 OR endtime>UNIX_TIMESTAMP()) AND fe_group IN ('','0')";
}

function typo3Batch(string $mode,int $last,int &$total): array {
    global $sourceInfo;
    $ids=implode(',',array_map('intval',$sourceInfo['pick']));
    $public=typoVisible();
    $tree="WITH RECURSIVE visible(uid) AS (
        SELECT uid FROM pages WHERE pid=0 AND uid IN ($ids) AND doktype=1 AND $public
        UNION ALL SELECT pages.uid FROM pages JOIN visible v ON pages.pid=v.uid WHERE doktype=1 AND $public) ";
    $queries=[
        'excluded'=>$tree."SELECT (SELECT COUNT(*) FROM pages)-COUNT(*) n FROM visible",
        'user'=>"SELECT uid id,username login,email,crdate stamp FROM fe_users WHERE disable=0 AND deleted=0
            AND starttime<=UNIX_TIMESTAMP() AND (endtime=0 OR endtime>UNIX_TIMESTAMP()) AND uid>$last",
        'post'=>"SELECT uid id,title,slug,pid parent,crdate stamp,tstamp modified FROM pages
            WHERE uid>$last AND doktype=1 AND $public"
    ];
    $cache=[];
    return sourceBatch($mode,$last,$queries,static function($r) use ($sourceInfo,$public,&$cache) {
        // Check only this batch's ancestors. Never walk the whole site for every cursor.
        $id=(int)$r['id'];
        $parent=(int)$r['parent'];
        $path=[];
        while ($parent && !isset($cache[$parent])) {
            if (isset($path[$parent])) return null;
            $path[$parent]=true;
            $page=sourceQuery("SELECT pid FROM pages WHERE uid=? AND doktype=1 AND $public",[$parent]);
            if (!$page) return null;
            $id=$parent;
            $parent=(int)$page[0]['pid'];
        }
        $allowed=$parent ? $cache[$parent] : in_array($id,$sourceInfo['pick'],true);
        foreach ($path as $uid=>$_) $cache[$uid]=$allowed;
        if (!$allowed) return null;
        $r['type']='page';
        $r['url']=$sourceInfo['home'].'/'.ltrim((string)$r['slug'],'/');
        $r['slug']=basename((string)$r['slug']);
        $r['body']='';
        $blocks=sourceQuery("SELECT uid,header,header_layout,bodytext,CType kind FROM tt_content WHERE pid=?
            AND colPos>=0 AND CType IN ('text','textpic','textmedia','image','header') AND $public ORDER BY colPos,sorting,uid",[$r['id']]);
        foreach ($blocks as $b) {
            if ($b['header']!=='' && (int)$b['header_layout']!==100) $r['body'].='<h2>'.htmlspecialchars($b['header'],ENT_QUOTES,'UTF-8').'</h2>';
            if (in_array($b['kind'],['text','textpic','textmedia'],true)) $r['body'].=$b['bodytext']."\n";
            if (!in_array($b['kind'],['image','textpic','textmedia'],true)) continue;
            $field=$b['kind']==='textmedia'?'assets':'image';
            $files=sourceQuery("SELECT f.identifier FROM sys_file_reference s JOIN sys_file f ON f.uid=s.uid_local
                JOIN sys_file_storage d ON d.uid=f.storage WHERE s.uid_foreign=? AND s.tablenames='tt_content'
                AND s.fieldname=? AND s.deleted=0 AND s.hidden=0 AND s.t3ver_wsid=0 AND s.t3ver_state=0
                AND s.sys_language_uid IN (-1,0) AND f.missing=0 AND f.storage=1 AND d.is_public=1 AND d.is_online=1
                AND d.driver='Local' ORDER BY s.sorting_foreign,s.uid",[$b['uid'],$field]);
            foreach ($files as $file) $r['body'].='<img src="fileadmin/'.htmlspecialchars(ltrim($file['identifier'],'/'),ENT_QUOTES,'UTF-8').'">';
        }
        $r['body']=preg_replace('~t3://page\?uid=(\d+)~','/index.php?id=$1',$r['body']);
        return $r;
    });
}
