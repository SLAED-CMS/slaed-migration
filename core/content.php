<?php
namespace SlaedMove;

# Bound the stored title after HTML escaping, without splitting an entity
function getLabel(string $raw, int $max): string {
    $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($raw), ENT_QUOTES | ENT_HTML5)));
    $text = mb_substr($text, 0, $max);
    while (mb_strlen(htmlspecialchars($text, ENT_QUOTES)) > $max) $text = mb_substr($text, 0, -1);
    return htmlspecialchars($text, ENT_QUOTES);
}

# Never let WordPress shortcodes or literal brackets become trusted SLAED directives
function filterLiteral(string $str): string {
    $str = preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $str);
    return strtr($str, ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;', '[' => '&#91;', ']' => '&#93;', '\\' => '&#92;',
        '*' => '\*', '_' => '\_', chr(96) => '&#96;', '~' => '\~', '#' => '\#']);
}
# Generate attachment syntax from vetted filenames only
function getAttachment(string $file, string $alt): string {
    $alt = trim(preg_replace('/[^\pL0-9 _.-]+/u', ' ', mb_substr($alt, 0, 100))) ?: 'Image';
    return "\n\n[attach=".$file.' align=center title='.$alt." size=full]\n\n";
}

# Rebuild simple post, page and category links after all destination IDs are known
function getLink(string $url): string {
    $url = trim($url);
    if ($url === '' || preg_match('/[\x00-\x20\x7f<>"\\\\]/', $url) || str_starts_with($url, '//')) return '';
    if (!preg_match('~^(https?://|mailto:|/|\?|#)~i', $url)) return '';
    $base = explode('#', $url, 2);
    $path = resolveLink($base[0]);
    if ($path) $url = $path.(isset($base[1]) ? '#'.$base[1] : '');
    return strtr($url, ['('=>'%28', ')'=>'%29', '['=>'%5B', ']'=>'%5D']);
}
# Preserve common Gutenberg blocks without executing shortcodes, embeds or arbitrary HTML
function getMarkdown(Dom\Node $node, string $mod): string {
    if ($node instanceof Dom\Text) return filterLiteral($node->textContent);
    if (!$node instanceof Dom\Element) return '';
    $tag = $node->localName;
    if (in_array($tag, ['script', 'style', 'svg', 'iframe', 'object', 'form', 'template', 'noscript'], true)) return '';
    $body = '';
    foreach ($node->childNodes as $child) $body .= getMarkdown($child, $mod);
    $text = trim($body);
    if ($tag === 'img' && $mod !== '') {
        $src = $node->getAttribute('src') ?? '';
            if (in_array(sourceId(),['wix','tilda','ucoz','squarespace','wxr'],true)) {
                if (in_array(sourceId(),['squarespace','wxr'],true)) {
                    global $job;
                    $src=$node->getAttribute('data-src')?:$src;
                    if (str_starts_with($src,'//')) $src='https:'.$src;
                    elseif (str_starts_with($src,'/')) {
                        $src=preg_replace('~^(https?://[^/]+).*$~i','$1',$job['home']).$src;
                    }
                }
                $link=preg_match('~^https?://~i',$src)?getLink($src):'';
                $label=filterLiteral(mb_substr($node->getAttribute('alt')?:'Image',0,100));
                return $link!==''?"\n\n[".$label."](".$link.")\n\n":$label;
            }
            $image = stagedImage($src,$mod);
            $alt = $node->getAttribute('alt') ?? '';
            return $image ? getAttachment($image['src'],$alt) : filterLiteral($alt);
    }
    if ($tag === 'a' && $text !== '' && !str_contains($text, '[')) {
        $url = getLink($node->getAttribute('href') ?? '');
        if ($url !== '') return '['.$text.']('.$url.')';
    }
    switch ($tag) {
        case 'p': case 'div': case 'figure': case 'section': case 'tr': case 'ul': case 'ol': case 'pre': case 'figcaption':
            return "\n\n".$text."\n\n";
        case 'br': return "  \n";
        case 'hr': return "\n\n---\n\n";
        case 'td': case 'th': return $text.' ';
        case 'b': case 'strong': return '**'.$text.'**';
        case 'i': case 'em': return '*'.$text.'*';
        case 'li': return ($node->parentNode->localName === 'ol' ? '1. ' : '- ').$text."\n";
        case 'blockquote': return "\n\n> ".str_replace("\n", "\n> ", $text)."\n\n";
        case 'h1': case 'h2': case 'h3': case 'h4': case 'h5': case 'h6': return "\n\n".str_repeat('#', (int)$tag[1]).' '.$text."\n\n";
        default: return $body;
    }
}

# Reject even a trusted tag assembled across several adjacent elements
function getSourceText(string $html, string $mod = ''): string {
    if (trim($html) === '') return '';
    $doc = Dom\HTMLDocument::createFromString('<!doctype html><body>'.$html, LIBXML_NOERROR, 'UTF-8');
    $text = trim(preg_replace("/\n(?:[ \t]*\n)+/", "\n\n", getMarkdown($doc->body, $mod)));
    checkImport(!preg_match('~\[(?:/?use(?:php|html)|block=|hide\]|tabs=)~i', $text), tr('directive'));
    return filterTrustedTags($text);
}
