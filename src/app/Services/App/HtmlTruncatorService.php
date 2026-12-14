<?php

namespace App\Services\App;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use DOMXPath;
use Illuminate\Support\Str;

class HtmlTruncatorService
{
    public function truncateTextInHtml(string $html, int $limit): string
    {
        if ($html === '' || $limit <= 0) {
            return '';
        }

        $body = $this->previewBody($html);
        if (! $body) {
            return '';
        }

        $remaining = $limit;
        $this->truncateChildren($body, $remaining);
        $preview = '';
        foreach ($body->childNodes as $child) {
            $preview .= $body->ownerDocument->saveHTML($child);
        }

        // A preview with many images or table cells can exceed a MySQL TEXT column.
        return strlen($preview) <= 65535 ? $preview : e(Str::limit($body->textContent, $limit));
    }

    public function previewText(string $html): string
    {
        return $this->previewBody($html)?->textContent ?? '';
    }

    /** @return list<array{src: string, alt: string}> */
    public function previewImages(string $html): array
    {
        $body = $this->previewBody($html);
        if (! $body) {
            return [];
        }

        $images = [];
        $xpath = new DOMXPath($body->ownerDocument);
        foreach ($xpath->query('.//img[normalize-space(@src) and not(ancestor::a or ancestor::summary)]', $body) as $image) {
            $images[] = ['src' => $image->getAttribute('src'), 'alt' => $image->getAttribute('alt')];
        }

        return $images;
    }

    private function previewBody(string $html): ?DOMElement
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->loadHTML('<meta charset="utf-8"><body>'.$html.'</body>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        // Remove the entire disclosure before counting characters or deriving page metadata.
        foreach (iterator_to_array($doc->getElementsByTagName('details')) as $details) {
            $details->replaceWith($doc->createTextNode(' '));
        }

        return $doc->getElementsByTagName('body')->item(0);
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
