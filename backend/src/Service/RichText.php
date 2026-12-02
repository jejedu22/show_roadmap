<?php

namespace App\Service;

/**
 * Texte mis en forme des blocs de la feuille de route (infos pratiques). Seules quelques balises et classes passent :
 * paragraphes, retours à la ligne, gras, italique, souligné, listes, et des « span » de classes connues (couleur du texte,
 * surlignage, police, taille). Tout le reste est retiré (attributs, styles, scripts, liens…) ; le texte est conservé.
 */
final class RichText
{
    /** Classes autorisées, par famille (une seule par famille sur un même span) */
    public const CLASSES = [
        'c' => ['c-ink', 'c-red', 'c-orange', 'c-green', 'c-blue', 'c-violet', 'c-grey'],
        'hl' => ['hl-yellow', 'hl-green', 'hl-pink', 'hl-blue'],
        'f' => ['f-serif', 'f-mono'],
        's' => ['s-small', 's-large'],
    ];

    private const BLOCKS = ['p', 'ul', 'ol', 'li'];
    private const INLINE = ['strong' => 'strong', 'b' => 'strong', 'em' => 'em', 'i' => 'em', 'u' => 'u'];
    private const MAX = 50000;

    public static function sanitize(string $html): string
    {
        if ('' === trim($html)) {
            return '';
        }
        $doc = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="root">'.mb_substr($html, 0, self::MAX * 2).'</div>', LIBXML_NONET | LIBXML_NOBLANKS);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $root = $doc->getElementById('root');
        $out = $root ? self::top($root) : '';
        $out = preg_replace('#<p>(\s|<br>)*</p>#', '', $out);
        $out = preg_replace('#(<br>\s*)+(</(p|li)>)#', '$2', $out);

        return trim(mb_substr($out, 0, self::MAX));
    }

    /** Texte brut (retours à la ligne pour les paragraphes, lignes et puces) : pour ce qui n'affiche pas la mise en forme. */
    public static function toText(string $html): string
    {
        $t = preg_replace(['#<br\s*/?>#i', '#</(p|div|li)>#i', '#<li[^>]*>#i'], ["\n", "\n", '• '], $html);
        $t = html_entity_decode(strip_tags((string) $t), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+\n/', "\n", $t)));
    }

    /** Texte brut d'un bloc existant → HTML équivalent (paragraphes, retours à la ligne) */
    public static function fromText(string $text): string
    {
        $paras = preg_split("/\R{2,}/u", trim($text));

        return implode('', array_map(fn ($p) => '<p>'.preg_replace('/\R/u', '<br>', htmlspecialchars(trim($p), ENT_QUOTES, 'UTF-8')).'</p>', array_filter($paras, fn ($p) => '' !== trim($p))));
    }

    /** Premier niveau : le texte hors paragraphe (première ligne saisie dans l'éditeur) est mis dans un paragraphe */
    private static function top(\DOMNode $root): string
    {
        [$s, $loose] = ['', ''];
        foreach ($root->childNodes as $c) {
            $html = self::node($c);
            if (preg_match('#^<(p|ul|ol)>#', $html)) {
                $s .= ('' !== trim($loose) ? '<p>'.trim($loose).'</p>' : '').$html;
                $loose = '';
            } else {
                $loose .= $html;
            }
        }

        return $s.('' !== trim($loose) ? '<p>'.trim($loose).'</p>' : '');
    }

    private static function children(\DOMNode $node): string
    {
        $s = '';
        foreach ($node->childNodes as $c) {
            $s .= self::node($c);
        }

        return $s;
    }

    private static function node(\DOMNode $n): string
    {
        if ($n instanceof \DOMText) {
            return htmlspecialchars($n->nodeValue ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        if (!$n instanceof \DOMElement) {
            return '';
        }
        $tag = strtolower($n->tagName);
        if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'template', 'head', 'title', 'svg', 'math'], true)) {
            return '';
        }
        $inner = self::children($n);

        return match (true) {
            'br' === $tag => '<br>',
            'div' === $tag => '<p>'.$inner.'</p>',
            in_array($tag, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true) => '<p><strong>'.$inner.'</strong></p>',
            in_array($tag, self::BLOCKS, true) => "<$tag>$inner</$tag>",
            isset(self::INLINE[$tag]) => '' === $inner ? '' : '<'.self::INLINE[$tag].'>'.$inner.'</'.self::INLINE[$tag].'>',
            'span' === $tag && ($cls = self::classes($n->getAttribute('class'))) && '' !== $inner => '<span class="'.$cls.'">'.$inner.'</span>',
            default => $inner, // balise inconnue (lien, police, tableau…) : son texte seulement
        };
    }

    private static function classes(string $attr): string
    {
        $keep = [];
        foreach (preg_split('/\s+/', trim($attr)) as $c) {
            foreach (self::CLASSES as $family => $allowed) {
                if (in_array($c, $allowed, true)) {
                    $keep[$family] = $c;
                }
            }
        }

        return implode(' ', $keep);
    }
}
