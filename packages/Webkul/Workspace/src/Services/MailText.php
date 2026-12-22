<?php

namespace Webkul\Workspace\Services;

use Illuminate\Support\HtmlString;

class MailText
{
    public static function plain(string $html): string
    {
        if ($html === '') {
            return '';
        }
        $dom = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($dom);
            foreach ($xpath->query('//script|//style|//head|//title|//iframe|//object|//noscript') as $node) {
                $node->parentNode?->removeChild($node);
            }
            foreach ($xpath->query('//a[@href]') as $node) {
                $href = trim($node->getAttribute('href'));
                if (preg_match('#^(https?://|mailto:)#i', $href) && ! preg_match('/[\x00-\x20]/', $href) && ! str_contains($node->textContent, $href)) {
                    $node->appendChild($dom->createTextNode(' ('.$href.')'));
                }
            }
            foreach ($xpath->query('//br|//p|//div|//section|//article|//tr|//li|//h1|//h2|//h3|//h4|//blockquote|//td|//th') as $node) {
                $space = in_array(strtolower($node->nodeName), ['td', 'th']) ? '  ' : "\n";
                $node->appendChild($dom->createTextNode($space));
            }
            $text = $dom->textContent;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        for ($i = 0; $i < 3; $i++) {
            $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($decoded === $text) {
                break;
            } $text = $decoded;
        }
        $text = preg_replace('/[\x{200B}-\x{200D}\x{2060}\x{FEFF}\x{00AD}\x{034F}]/u', '', $text);
        $text = preg_replace('/@(?:media|font-face|import|supports|keyframes)[^{]*\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}/', ' ', $text);
        $text = preg_replace('/^(?:\s*[^{}\s][^{}]{0,200}?\{(?:\s*|[^{}]*:[^{}]*)\})+/u', ' ', $text);
        $text = preg_replace('/[ \t\x{00A0}]+/u', ' ', $text);
        $text = preg_replace('/[ \t]+\n/', "\n", $text);

        return trim(preg_replace('/\n[ \t]*\n(?:[ \t]*\n)+/', "\n\n", $text));
    }

    /** Escaped plain text with only explicit web/email links; never renders message HTML. */
    public static function linked(string $text): HtmlString
    {
        preg_match_all('~\b(?:https?://|www\.)[^\s<>"\x27]+|\b[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}\b~i', $text, $matches, PREG_OFFSET_CAPTURE);
        $html = '';
        $offset = 0;
        foreach ($matches[0] as [$match,$start]) {
            $html .= e(substr($text, $offset, $start - $offset));
            $label = rtrim($match, '.,;!?');
            while (str_ends_with($label, ')') && substr_count($label, ')') > substr_count($label, '(')) {
                $label = substr($label, 0, -1);
            }
            $url = preg_match('~^www\.~i', $label) ? 'https://'.$label : (preg_match('~^https?://~i', $label) ? $label : 'mailto:'.$label);
            $html .= '<a class="ws-link" style="text-decoration:underline;overflow-wrap:anywhere" href="'.e($url).'" target="_blank" rel="noopener noreferrer">'.e($label).'</a>';
            $offset = $start + strlen($label);
        }

        return new HtmlString($html.e(substr($text, $offset)));
    }

    public static function mime(array $part): string
    {
        $plain = [];
        $html = [];
        $collect = function ($node) use (&$collect, &$plain, &$html) {
            if (! empty($node['filename'])) {
                return;
            }
            if (isset($node['body']['data'])) {
                $text = base64_decode(strtr($node['body']['data'], '-_', '+/'), true);
                if ($text !== false && trim($text) !== '') {
                    if (($node['mimeType'] ?? '') === 'text/plain') {
                        $plain[] = $text;
                    } elseif (($node['mimeType'] ?? '') === 'text/html') {
                        $html[] = $text;
                    }
                }
            }
            foreach ($node['parts'] ?? [] as $child) {
                $collect($child);
            }
        };
        $collect($part);

        return $plain[0] ?? (isset($html[0]) ? self::plain($html[0]) : '');
    }
}
