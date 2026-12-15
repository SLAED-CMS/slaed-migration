<?php
namespace SlaedMove;
function modxBatch(string $mode,int $last,int &$total): array {
    return documentBatch(false,$mode,$last);
}
function documentBatch(bool $evo,string $mode,int $last): array {
    global $sourceInfo;
    $public="p.published=1 AND p.deleted=0 AND p.type='document' AND p.pub_date<=UNIX_TIMESTAMP()
        AND (p.unpub_date=0 OR p.unpub_date>UNIX_TIMESTAMP()) AND NOT EXISTS
        (SELECT 1 FROM #__document_groups g WHERE g.document=p.id)";
    $public.=$evo?" AND p.privateweb=0":" AND p.context_key='web' AND p.class_key IN ('modDocument',CONCAT('MODX',CHAR(92),'Revolution',CHAR(92),'modDocument'))";
    $url=$evo?"''":"p.uri";
    $active=$evo?'':'u.active=1 AND ';
    $queries=[
        'excluded'=>"SELECT COUNT(*) n FROM #__site_content p WHERE NOT ($public)",
        'user'=>"SELECT u.id,u.username login,a.email FROM #__users u JOIN #__user_attributes a ON a.internalKey=u.id
            WHERE {$active}a.blocked=0 AND a.blockeduntil<=UNIX_TIMESTAMP() AND (a.blockedafter=0 OR a.blockedafter>UNIX_TIMESTAMP()) AND u.id>$last",
        'post'=>"SELECT p.id,p.pagetitle title,p.alias slug,p.parent,p.introtext intro,p.content body,p.createdby author,
            COALESCE(NULLIF(p.pub_date,0),p.createdon) stamp,p.editedon modified,$url path
            FROM #__site_content p WHERE $public AND p.id>$last"
    ];
    return sourceBatch($mode,$last,$queries,static function($r) use ($sourceInfo,$evo) {
        $r['type']='page';
        $r['url']=$sourceInfo['home'].'/'.($r['path']?ltrim($r['path'],'/'):'index.php?id='.$r['id']);
        unset($r['path']);
        foreach (['body','intro'] as $k) {
            $r[$k]=str_replace(['[[++site_url]]','[[++base_url]]','[(site_url)]','[(base_url)]'],$sourceInfo['home'].'/',(string)$r[$k]);
            $r[$k]=preg_replace('!\[\[~(\d+)\]\]|\[~(\d+)~\]!','/index.php?id=$1$2',$r[$k]);
            // CMS tags contain template code or parameters, never run or export them.
            for ($n=0;$n<8;$n++) {
                $c=preg_replace('~\[\[[^\[\]]*\]\]|\[(?:!|\*|\+|\(|\{)[^\[\]]*(?:!|\*|\+|\)|\})\]~s','',$r[$k]);
                if ($c===$r[$k]) break;
                $r[$k]=$c;
            }
        }
        return $r;
    });
}
