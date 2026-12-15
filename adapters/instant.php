<?php
namespace SlaedMove;

// Keep numeric IDs distinct between content types even when multiple lists are selected.
function instantBatch(string $mode,int $last,int &$total): array {
    global $sourceInfo;
    $parts=[];
    $visible="p.is_pub=1 AND p.is_approved=1 AND p.is_private=0 AND COALESCE(p.is_deleted,0)=0
        AND COALESCE(p.is_parent_hidden,0)=0 AND COALESCE(p.parent_id,0)=0 AND p.date_pub<=NOW()
        AND (p.date_pub_end IS NULL OR p.date_pub_end>NOW())";
    foreach (['news'=>1,'articles'=>2,'pages'=>3] as $name=>$suffix) {
        if (!in_array($name,$sourceInfo['pick'],true)) continue;
        // Seek on the native PK before merging content types. The composite cursor
        // can fall between two types sharing the same numeric source ID.
        $after=intdiv($last,10)-($suffix>$last%10?1:0);
        $after=max(0,$after);
        $table='#__con_'.$name;
        $cats=$table.'_cats';
        $ok="COALESCE(c.is_hidden,0)=0 AND NOT EXISTS (SELECT 1 FROM $cats a
            WHERE a.ns_left<c.ns_left AND a.ns_right>c.ns_right AND a.is_hidden=1)";
        $public="$visible AND EXISTS (SELECT 1 FROM $cats c WHERE c.id=p.category_id AND $ok)";
        $parts['excluded'][]="SELECT COUNT(*) n FROM $table p WHERE NOT ($public)";
        if ($name!=='pages') $parts['cat'][]="SELECT c.id*10+$suffix id,c.title,c.slug,IF(c.parent_id>1,c.parent_id*10+$suffix,0) parent
            FROM $cats c WHERE c.id>1 AND $ok AND c.id>$after ORDER BY c.id LIMIT 40";
        $columns=$mode==='post'?array_column(sourceQuery("SHOW COLUMNS FROM $table"),'Field'):[];
        $photo=in_array('photo',$columns,true)?"p.photo":"NULL";
        $teaser=in_array('teaser',$columns,true)?"p.teaser":"NULL";
        $parts['post'][]="SELECT p.id*10+$suffix id,p.title,p.slug,p.user_id author,p.content body,$photo cover_data,$teaser intro,
            UNIX_TIMESTAMP(p.date_pub) stamp,UNIX_TIMESTAMP(p.date_last_modified) modified,
            IF(p.category_id>1,p.category_id*10+$suffix,0) cat,'$name' list_name
            FROM $table p FORCE INDEX (PRIMARY) STRAIGHT_JOIN $cats c ON c.id=p.category_id
            WHERE p.id>$after AND $visible AND $ok ORDER BY p.id LIMIT 10";
    }
    $queries=['user'=>"SELECT id,nickname login,email,UNIX_TIMESTAMP(date_reg) stamp FROM #__users
        WHERE COALESCE(is_locked,0)=0 AND COALESCE(is_deleted,0)=0 AND id>$last"];
    // Each branch needs at most one sourceBatch page to construct a global page.
    foreach ($parts as $key=>$list) {
        $branches=[];
        foreach ($list as $i=>$sql) $branches[]="SELECT * FROM ($sql) b$i";
        $queries[$key]=implode(' UNION ALL ',$branches);
    }
    $queries['excluded']='SELECT SUM(n) n FROM ('.$queries['excluded'].') x';
    return sourceBatch($mode,$last,$queries,static function($r,$kind) use ($sourceInfo) {
        if ($kind==='post') {
            if ($r['list_name']==='pages') $r['type']='page';
            elseif ($r['cat']) $r['cats']=[(int)$r['cat']];
            if ($r['slug']) $r['url']=$sourceInfo['home'].'/'.$r['list_name'].'/'.$r['slug'].'.html';
            if (preg_match('~^content_item:[ \\t]*([a-z0-9_./-]+)[ \\t]*$~mi',(string)$r['cover_data'],$match)) {
                $r['image']='upload/'.ltrim($match[1],'/');
            }
            unset($r['list_name'],$r['cat'],$r['cover_data']);
        }
        return $r;
    });
}
