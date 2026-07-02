<?php

namespace App\Services\Procurement;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Illuminate\Support\Str;

class ProcurementDetailExtractor
{
    public function extract(string $html, string $baseUrl): array
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($dom);
        $bodyText = trim((string) preg_replace('/\s+/u', ' ', $dom->textContent ?? ''));

        return [
            'published_on' => $this->extractDate($bodyText),
            'document_url' => $this->extractDocumentUrl($xpath, $baseUrl),
            'excerpt' => $this->extractExcerpt($xpath),
        ];
    }

    private function extractDate(string $text): ?string
    {
        if (preg_match('/(\d{2})\/(\d{2})\/(\d{4})/', $text, $matches) === 1) {
            return "{$matches[3]}-{$matches[1]}-{$matches[2]}";
        }

        return null;
    }

    private function extractDocumentUrl(DOMXPath $xpath, string $baseUrl): ?string
    {
        foreach ($xpath->query('//a[@href]') as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $href = trim((string) $node->getAttribute('href'));
            $text = Str::lower(trim((string) $node->textContent));

            if ($href === '') {
                continue;
            }

            if (Str::endsWith(Str::lower($href), '.pdf') || Str::contains($text, 'pdf')) {
                return $this->resolveUrl($baseUrl, $href);
            }
        }

        return null;
    }

    private function extractExcerpt(DOMXPath $xpath): ?string
    {
        foreach ([
            "//div[contains(@class,'field-name-body')]//p[normalize-space()]",
            "//div[contains(@class,'field-item')]//p[normalize-space()]",
            '//article//p[normalize-space()]',
            "//div[contains(@class,'node')]//p[normalize-space()]",
        ] as $query) {
            $node = $xpath->query($query)->item(0);

            if ($node instanceof DOMNode) {
                $text = trim((string) preg_replace('/\s+/u', ' ', $node->textContent ?? ''));
                if ($text !== '') {
                    return $text;
                }
            }
        }

        return null;
    }

    private function resolveUrl(string $baseUrl, string $href): string
    {
        if (Str::startsWith($href, ['http://', 'https://'])) {
            return $href;
        }

        $parts = parse_url($baseUrl);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return $href;
        }

        $origin = $parts['scheme'].'://'.$parts['host'];

        if (Str::startsWith($href, '/')) {
            return $origin.$href;
        }

        return rtrim($origin, '/').'/'.$href;
    }
}
