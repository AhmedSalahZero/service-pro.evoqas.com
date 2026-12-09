<?php

namespace App\Support;

/**
 * Cleans formatted text (dashboard notes) before it is stored.
 * Keeps ordinary formatting (bold, italic, lists, headings, links, simple colours)
 * and removes everything that can run program code in the reader's browser.
 */
class HtmlSanitizer
{
    private const TAGS = [
        'p', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'blockquote', 'span', 'div', 'a', 'code', 'pre', 'hr', 'sub', 'sup',
        'table', 'thead', 'tbody', 'tr', 'td', 'th',
    ];
    /** Tags removed together with everything inside them. */
    private const DROP_WITH_CONTENT = ['script', 'style', 'iframe', 'object', 'embed', 'noscript', 'template', 'svg', 'math', 'link', 'meta', 'form', 'textarea', 'select', 'button', 'head', 'title'];
    private const STYLE_PROPS = ['color', 'background-color', 'font-weight', 'font-style', 'text-decoration', 'text-align'];

    public static function clean(?string $html): string
    {
        $html = (string) $html;
        if (trim($html) === '') {
            return '';
        }

        $prev = libxml_use_internal_errors(true);
        $doc  = new \DOMDocument('1.0', 'UTF-8');
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="__root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $root = $doc->getElementById('__root');
        if (! $root) {
            return e($html);
        }
        self::walk($root);

        $out = '';
        foreach (iterator_to_array($root->childNodes) as $child) {
            $out .= $doc->saveHTML($child);
        }
        return $out;
    }

    private static function walk(\DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof \DOMComment || $child instanceof \DOMProcessingInstruction) {
                $node->removeChild($child);
                continue;
            }
            if (! $child instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);

            if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
                $node->removeChild($child);
                continue;
            }
            if (! in_array($tag, self::TAGS, true)) {
                // unknown tag (img, input, font ...): drop the tag, keep its harmless text
                self::walk($child);
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }

            foreach (iterator_to_array($child->attributes) as $attr) {
                $name = strtolower($attr->name);
                if ($tag === 'a' && $name === 'href' && preg_match('#^\s*(https?://|mailto:|/|\#)#i', html_entity_decode($attr->value))) {
                    continue;
                }
                if ($name === 'style') {
                    $safe = self::cleanStyle($attr->value);
                    if ($safe !== '') {
                        $child->setAttribute('style', $safe);
                        continue;
                    }
                }
                $child->removeAttribute($attr->name);
            }
            if ($tag === 'a') {
                $child->setAttribute('rel', 'noopener noreferrer');
                $child->setAttribute('target', '_blank');
            }
            self::walk($child);
        }
    }

    private static function cleanStyle(string $style): string
    {
        $keep = [];
        foreach (explode(';', $style) as $decl) {
            if (! str_contains($decl, ':')) continue;
            [$prop, $val] = array_map('trim', explode(':', $decl, 2));
            $prop = strtolower($prop);
            if (in_array($prop, self::STYLE_PROPS, true) && preg_match('/^[#a-z0-9 .,%()\-]+$/i', $val) && ! preg_match('/url|expression|javascript/i', $val)) {
                $keep[] = "$prop: $val";
            }
        }
        return implode('; ', $keep);
    }
}
