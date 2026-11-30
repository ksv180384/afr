<?php

namespace App\Services\App;

use DOMDocument;
use DOMNode;
use DOMText;
use Illuminate\Support\Str;

class HtmlTruncatorService
{
    public function truncateTextInHtml(string $html, int $limit): string
    {
        if ($html === '' || $limit <= 0) {
            return '';
        }

        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->loadHTML('<meta charset="utf-8"><body>'.$html.'</body>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $body = $doc->getElementsByTagName('body')->item(0);
        if (!$body) {
            return '';
        }

        $remaining = $limit;
        $this->truncateChildren($body, $remaining);
        $preview = '';
        foreach ($body->childNodes as $child) {
            $preview .= $doc->saveHTML($child);
        }

        // A preview with many images or table cells can exceed a MySQL TEXT column.
        return strlen($preview) <= 65535 ? $preview : e(Str::limit($body->textContent, $limit));
    }

    private function truncateChildren(DOMNode $parent, int &$remaining): void
    {
        for ($node = $parent->firstChild; $node; $node = $next) {
            $next = $node->nextSibling;
            if ($remaining === 0) {
                $parent->removeChild($node);
            } elseif ($node instanceof DOMText) {
                $length = mb_strlen($node->data);
                if ($length > $remaining) {
                    $node->data = mb_substr($node->data, 0, $remaining).'…';
                }
                $remaining = max(0, $remaining - $length);
            } elseif ($node->hasChildNodes()) {
                $this->truncateChildren($node, $remaining);
            }
        }
    }
}
