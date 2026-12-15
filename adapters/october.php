<?php
namespace SlaedMove;

function octoberBatch(string $mode,int $last,int &$total): array {
    global $sourceInfo;
    $sourceInfo['db']->exec("SET time_zone='+00:00'");
    $visible='published=1 AND published_at IS NOT NULL AND published_at<=UTC_TIMESTAMP()';
    $queries=[
        'excluded'=>"SELECT COUNT(*) n FROM #__rainlab_blog_posts WHERE NOT ($visible)",
        'cat'=>"SELECT c.id,c.name title,c.slug,c.parent_id parent,c.description intro FROM #__rainlab_blog_categories c
            WHERE c.id>$last AND EXISTS (SELECT 1 FROM #__rainlab_blog_posts_categories a
            JOIN #__rainlab_blog_posts p ON p.id=a.post_id WHERE a.category_id=c.id AND $visible)",
        'post'=>"SELECT id,title,slug,excerpt intro,COALESCE(NULLIF(content_html,''),content) body,
            UNIX_TIMESTAMP(published_at) stamp,UNIX_TIMESTAMP(updated_at) modified FROM #__rainlab_blog_posts WHERE $visible AND id>$last"
    ];
    return sourceBatch($mode,$last,$queries,static function($r,$kind) {
        if ($kind==='post') {
            $r['cats']=array_map('intval',array_column(sourceQuery("SELECT category_id FROM #__rainlab_blog_posts_categories WHERE post_id=? ORDER BY category_id",[$r['id']]),'category_id'));
            $r['body']=str_replace('october://media/','/storage/app/media/',(string)$r['body']);
        }
        return $r;
    });
}
