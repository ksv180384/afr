<?php

namespace App\Services\App;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMNodeList;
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

        // A preview with many images or table cells can exceed a MySQL TEXT column.
        $preview = $this->innerHtml($body);

        return strlen($preview) <= 65535 ? $preview : e(Str::limit($body->textContent, $limit));
    }

    private function innerHtml(DOMElement $body): string
    {
        $preview = '';
        foreach ($body->childNodes as $child) {
            $preview .= $body->ownerDocument->saveHTML($child);
        }

        return $preview;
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
        foreach ($this->galleryNodes($body) as $image) {
            $images[] = ['src' => $image->getAttribute('src'), 'alt' => $image->getAttribute('alt')];
        }

        return $images;
    }

    /** @return array{images_count: int, feed_preview: ?string} */
    public function feedGallery(string $html, string $preview): array
    {
        $body = $this->previewBody($html);
        $images = $body ? $this->galleryNodes($body) : null;
        $count = $images?->length ?? 0;
        if ($count < 2) {
            return ['images_count' => $count, 'feed_preview' => null];
        }

        // Preserve the cover's place in the preview, or append it if the text was cut earlier.
        $card = $this->previewBody($preview);
        $cover = $card->ownerDocument->importNode($images->item(0), true);
        $first = $this->galleryNodes($card)->item(0);
        foreach (iterator_to_array($card->getElementsByTagName('img')) as $image) {
            if ($image === $first) {
                $image->replaceWith($cover);
                continue;
            }
            $parent = $image->parentNode;
            $image->remove();
            while ($parent !== $card && in_array($parent->nodeName, ['p', 'a', 'span', 'strong', 'em'], true)
                && ! $parent->childElementCount && trim($parent->textContent) === '') {
                $empty = $parent;
                $parent = $empty->parentNode;
                $empty->remove();
            }
        }
        if (! $first) {
            $card->appendChild($cover);
        }

        return ['images_count' => $count, 'feed_preview' => $this->innerHtml($card)];
    }

    private function galleryNodes(DOMElement $body): DOMNodeList
    {
        return (new DOMXPath($body->ownerDocument))->query(
            './/img[normalize-space(@src) and not(ancestor::a or ancestor::summary)]', $body
        );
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
