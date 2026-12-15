<?php
namespace SlaedMove;

# Count each source record once. The measurement is carried in the signed export cursor.
function exportCount(string $where): int {
    global $wpdb;
    $sum = $wpdb->get_var("SELECT
        (SELECT COUNT(*) FROM {$wpdb->users} WHERE ID>0)
        + (SELECT COUNT(*) FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} x ON x.term_id=t.term_id
           WHERE x.taxonomy IN ('category','post_tag') AND t.term_id>0)
        + (SELECT COUNT(*) FROM {$wpdb->posts} WHERE $where AND ID>0)
        + (SELECT COUNT(*) FROM {$wpdb->comments} c JOIN {$wpdb->posts} p ON c.comment_post_ID=p.ID
           WHERE $where AND c.comment_type IN ('','comment') AND c.comment_approved IN ('0','1') AND c.comment_ID>0)
        + (SELECT COUNT(*) FROM {$wpdb->posts} a LEFT JOIN {$wpdb->posts} p ON p.ID=a.post_parent
           WHERE a.post_type='attachment' AND a.post_status='inherit' AND a.post_password='' AND a.post_mime_type LIKE 'image/%'
           AND (a.post_parent=0 OR (p.post_status='publish' AND p.post_password='' AND p.post_type IN ('page','post'))) AND a.ID>0)");
    checkImport(is_numeric($sum) && !$wpdb->last_error, tr('read'));
    return (int)$sum;
}
function wordpressBatch(string $mode, int $last, int &$total): array {
    global $wpdb, $wp_version;
    $items = [];
    $size = 0;
    $rows = [];
    $where = "post_type IN ('post','page') AND post_status='publish' AND post_password=''";
    $limit = $mode === 'comment' && $total > 1000 ? 80 : 40;
    switch ($mode) {
        case 'start':
            $total = exportCount($where);
            $excluded = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN ('post','page')
                AND post_status NOT IN ('trash','auto-draft') AND (post_status<>'publish' OR post_password<>'')");
            $items[] = manifest($excluded);
            break;
        case 'user':
            $sql = "SELECT ID id, user_login login, user_email email, user_registered stamp FROM {$wpdb->users} WHERE ID>%d ORDER BY ID LIMIT %d";
            break;
        case 'cat':
        case 'tag':
            $kind = $mode === 'tag' ? 'post_tag' : 'category';
            $sql = "SELECT t.term_id id, t.name title, t.slug, x.parent, x.description intro FROM {$wpdb->terms} t
                JOIN {$wpdb->term_taxonomy} x ON x.term_id=t.term_id WHERE x.taxonomy='$kind' AND t.term_id>%d ORDER BY t.term_id LIMIT %d";
            break;
        case 'post':
            $limit = 12;
            if ($total > 1000) {
                $sizes = $wpdb->get_col($wpdb->prepare("SELECT LENGTH(post_content)+LENGTH(post_excerpt) FROM {$wpdb->posts} WHERE $where AND ID>%d ORDER BY ID LIMIT 60", $last));
                checkImport(!$wpdb->last_error,tr('read'));
                $bytes = 0;
                $limit = 0;
                foreach ($sizes as $length) {
                    if ($limit && $bytes + $length > 1048576) break;
                    $bytes += $length;
                    ++$limit;
                }
                $limit = max(1,$limit);
            }
            $sql = "SELECT ID id, post_author author, post_type type, post_parent parent, post_name slug, post_title title, post_content body,
                post_excerpt intro, post_date_gmt stamp, post_modified_gmt modified, comment_status discussion
                FROM {$wpdb->posts} WHERE $where AND ID>%d ORDER BY ID LIMIT %d";
            break;
        case 'comment':
            $sql = "SELECT c.comment_ID id,c.comment_post_ID post,c.comment_parent parent,c.user_id author,c.comment_author guest,
                c.comment_content body,c.comment_date_gmt stamp,c.comment_approved approved FROM {$wpdb->comments} c
                JOIN {$wpdb->posts} p ON c.comment_post_ID=p.ID WHERE $where AND c.comment_type IN ('','comment') AND c.comment_approved IN ('0','1')
                AND c.comment_ID>%d ORDER BY c.comment_ID LIMIT %d";
            break;
        case 'photo':
            $limit = 20;
            $sql = "SELECT a.ID id FROM {$wpdb->posts} a LEFT JOIN {$wpdb->posts} p ON p.ID=a.post_parent
                WHERE a.post_type='attachment' AND a.post_status='inherit' AND a.post_password='' AND a.post_mime_type LIKE 'image/%%'
                AND (a.post_parent=0 OR (p.post_status='publish' AND p.post_password='' AND p.post_type IN ('page','post')))
                AND a.ID>%d ORDER BY a.ID LIMIT %d";
            break;
    }
    if (isset($sql)) {
        $items = $wpdb->get_results($wpdb->prepare($sql, $last, $limit), ARRAY_A);
        checkImport(is_array($items) && !$wpdb->last_error, tr('read'));
    }
    $more = false;
    $folder = wp_get_upload_dir();
    $root = realpath($folder['basedir']);
    foreach ($items as $item) {
        if ($size > ($mode === 'photo' ? 6291456 : 2097152)) {
            $more = true;
            break;
        }
        $id = $last = (int)$item['id'];
        $file = '';
        if ($mode === 'post') {
            $item['url'] = get_permalink($id);
            $item['cover'] = (int)get_post_thumbnail_id($id);
            $item['sticky'] = is_sticky($id);
            $item['cats'] = wp_get_post_categories($id);
            $item['tags'] = wp_get_post_tags($id, ['fields'=>'ids']);
            checkImport(is_array($item['cats']) && is_array($item['tags']), tr('terms', $id));
        } elseif ($mode === 'cat' || $mode === 'tag') {
            $url = get_term_link($id, $kind);
            $item['url'] = is_string($url) ? $url : '';
        } elseif ($mode === 'photo') {
            $path = get_attached_file($id, true);
            $path = $path ? realpath($path) : false;
            $item['url'] = (string)wp_get_attachment_url($id);
            $item['size'] = 0;
            if ($root && $path && strpos($path, $root.DIRECTORY_SEPARATOR) === 0 && is_file($path) && is_readable($path)) {
                $info = function_exists('wp_getimagesize') ? wp_getimagesize($path) : getimagesize($path);
                if ($info && in_array($info['mime'], ['image/jpeg','image/webp','image/avif','image/gif','image/png'], true)) {
                    $file = $path;
                    $item['size'] = filesize($path);
                    $item['hash'] = hash_file('sha256', $path);
                }
            }
        }
        $rows[] = [$mode,$item,$file];
        $size += strlen(encode($item))+($item['size']??0);
    }
    return [$rows,$last,$more || count($items) >= $limit];
}
