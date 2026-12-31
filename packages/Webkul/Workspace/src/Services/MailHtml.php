<?php

namespace Webkul\Workspace\Services;

use HTMLPurifier;
use HTMLPurifier_Config;

/**
 * Email bodies made safe to show as real email: formatting, images and clickable
 * links kept; scripts, forms, frames, event handlers and unsafe URLs removed.
 * The inbox also shows the result in a sandboxed frame with no scripts allowed.
 */
class MailHtml
{
    protected ?HTMLPurifier $purifier = null;

    public function render(?string $body): string
    {
        $body = (string) $body;
        if (trim($body) === '') {
            return '';
        }

        // Plain-text mail: keep its line breaks and turn web addresses into links.
        if (! preg_match('/<(html|body|div|p|br|table|span|a|img|font|b|i|ul|ol|h[1-6])\b/i', $body)) {
            return '<div style="white-space:pre-wrap">'.$this->linkify(e($body)).'</div>';
        }

        $body = preg_replace('#<(style|script|head|title)\b[^>]*>.*?</\1>#is', '', $body);

        return $this->linkTextNodes(trim($this->purifier()->purify($body)));
    }

    /** Web addresses and email addresses in escaped text, as links. */
    public function linkify(string $escaped): string
    {
        return preg_replace_callback('~\b(https?://[^\s<>"\']+[^\s<>"\'.,;:!?)\]]|www\.[^\s<>"\']+[^\s<>"\'.,;:!?)\]]|[\w.+-]+@[\w-]+(?:\.[\w-]+)+)~i', function ($m) {
            $text = $m[1];
            $href = str_contains($text, '@') && ! str_contains($text, '/') ? 'mailto:'.$text : (str_starts_with(strtolower($text), 'www.') ? 'https://'.$text : $text);

            return '<a href="'.$href.'" target="_blank" rel="noopener noreferrer">'.$text.'</a>';
        }, $escaped);
    }

    /** Link bare URLs in formatted mail without touching existing anchors or attributes. */
    protected function linkTextNodes(string $html): string
    {
        $document = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>', LIBXML_NONET);
            $nodes = iterator_to_array((new \DOMXPath($document))->query('//body//text()[not(ancestor::a)]'));
            foreach ($nodes as $node) {
                if (! preg_match('~https?://|www\.|[\w.+-]+@[\w-]+\.~i', $node->nodeValue)) {
                    continue;
                }
                $linked = new \DOMDocument('1.0', 'UTF-8');
                $linked->loadHTML('<?xml encoding="UTF-8"><html><body>'.MailText::linked($node->nodeValue).'</body></html>', LIBXML_NONET);
                foreach (iterator_to_array($linked->getElementsByTagName('body')->item(0)->childNodes) as $child) {
                    $node->parentNode->insertBefore($document->importNode($child, true), $node);
                }
                $node->parentNode->removeChild($node);
            }
            $result = '';
            foreach ($document->getElementsByTagName('body')->item(0)->childNodes as $child) {
                $result .= $document->saveHTML($child);
            }

            return trim($result);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    protected function purifier(): HTMLPurifier
    {
        if ($this->purifier) {
            return $this->purifier;
        }
        $config = HTMLPurifier_Config::createDefault();
        $cache = storage_path('framework/cache/mail-html');
        if (! is_dir($cache)) {
            @mkdir($cache, 0775, true);
        }
        $config->set('Cache.SerializerPath', is_writable($cache) ? $cache : null);
        $config->set('Cache.DefinitionImpl', is_writable($cache) ? 'Serializer' : null);
        $config->set('HTML.Doctype', 'HTML 4.01 Transitional');
        $config->set('HTML.ForbiddenElements', ['form', 'input', 'button', 'select', 'textarea', 'iframe', 'object', 'embed', 'script', 'style']);
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true, 'data' => true]);
        $config->set('URI.SafeIframeRegexp', null);
        $config->set('HTML.TargetBlank', true);
        $config->set('HTML.TargetNoreferrer', true);
        $config->set('HTML.TargetNoopener', true);
        $config->set('Attr.AllowedFrameTargets', ['_blank']);
        $config->set('CSS.AllowTricky', true);
        $config->set('CSS.Proprietary', false);
        $config->set('AutoFormat.RemoveEmpty', false);

        return $this->purifier = new HTMLPurifier($config);
    }
}
