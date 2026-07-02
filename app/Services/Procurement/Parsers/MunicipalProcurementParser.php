<?php

namespace App\Services\Procurement\Parsers;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Illuminate\Support\Str;

class MunicipalProcurementParser
{
    private const PROCUREMENT_HEADINGS = [
        'public procurement notices',
        'public procurement/tender notices',
        'public procurement / tender notices',
        'सार्वजनिक खरिद/बोलपत्र सूचना',
        'सार्वजनिक खरीद / बोलपत्र सूचना',
    ];

    private const NEWS_HEADINGS = [
        'ताजा समाचार',
        'notice / information',
        'सूचना तथा समाचार',
        'news',
        'news & notices',
        'news and notices',
    ];

    public function parse(array $source, array $page, string $html): array
    {
        $dom = $this->loadDom($html);
        $xpath = new DOMXPath($dom);
        $pageType = (string) ($page['type'] ?? 'news');
        $pageUrl = (string) ($page['url'] ?? '');
        $candidates = [];

        foreach ($xpath->query("//div[contains(@class,'view-content')]") as $container) {
            if (! $container instanceof DOMElement) {
                continue;
            }

            $heading = $this->findHeading($container);
            if (! $this->shouldInspectContainer($heading, $pageType, $pageUrl)) {
                continue;
            }

            foreach ($xpath->query('.//a[@href]', $container) as $anchor) {
                if (! $anchor instanceof DOMElement) {
                    continue;
                }

                if ($this->shouldSkipAnchor($anchor)) {
                    continue;
                }

                $title = $this->cleanText($anchor->textContent ?? '');
                if ($title === '' || mb_strlen($title) < 5) {
                    continue;
                }

                $href = $this->resolveUrl((string) ($source['base_url'] ?? ''), (string) $anchor->getAttribute('href'));
                if ($href === '') {
                    continue;
                }

                $row = $this->findRowNode($anchor);
                $rowText = $this->cleanText($row?->textContent ?? $title);

                $candidates[] = [
                    'title' => $title,
                    'notice_url' => $href,
                    'published_on' => $this->extractPublishedDate($rowText),
                    'context_heading' => $heading,
                    'page_type' => $pageType,
                    'page_url' => $pageUrl,
                    'row_text' => $rowText,
                ];
            }
        }

        return collect($candidates)
            ->unique(fn (array $candidate) => $candidate['notice_url'].'|'.$candidate['title'])
            ->values()
            ->all();
    }

    private function shouldInspectContainer(string $heading, string $pageType, string $pageUrl): bool
    {
        if ($pageType === 'procurement') {
            return $heading === ''
                || $this->matchesAny($heading, self::PROCUREMENT_HEADINGS)
                || Str::contains(Str::lower($pageUrl), 'public-procurement');
        }

        return $this->matchesAny($heading, array_merge(self::NEWS_HEADINGS, self::PROCUREMENT_HEADINGS))
            || $pageUrl === ''
            || Str::endsWith($pageUrl, '/')
            || Str::contains(Str::lower($pageUrl), 'news-notices');
    }

    private function findHeading(DOMElement $container): string
    {
        $node = $container;

        while ($node) {
            if ($node instanceof DOMElement && Str::contains($node->getAttribute('class'), 'block')) {
                foreach (['.//h1', './/h2', './/h3', './/h4', ".//*[contains(@class,'section-title')]", ".//*[contains(@class,'block-title')]"] as $query) {
                    $xpath = new DOMXPath($node->ownerDocument);
                    $headingNode = $xpath->query($query, $node)->item(0);

                    if ($headingNode instanceof DOMNode) {
                        $heading = $this->cleanText($headingNode->textContent ?? '');
                        if ($heading !== '') {
                            return $heading;
                        }
                    }
                }
            }

            $node = $node->parentNode;
        }

        return '';
    }

    private function shouldSkipAnchor(DOMElement $anchor): bool
    {
        $href = trim((string) $anchor->getAttribute('href'));
        if ($href === '' || $href === '#' || Str::startsWith(Str::lower($href), 'javascript:')) {
            return true;
        }

        $title = Str::lower($this->cleanText($anchor->textContent ?? ''));
        if (in_array($title, ['more', 'next', 'last', 'अन्य', 'बाँकी समाचार'], true)) {
            return true;
        }

        if (Str::contains($href, 'page=')) {
            return true;
        }

        $node = $anchor;
        while ($node) {
            if ($node instanceof DOMElement) {
                $class = ' '.Str::lower($node->getAttribute('class')).' ';
                if (Str::contains($class, ' pager ') || Str::contains($class, ' more-link ')) {
                    return true;
                }
            }

            $node = $node->parentNode;
        }

        return false;
    }

    private function findRowNode(DOMElement $anchor): ?DOMNode
    {
        $node = $anchor;

        while ($node) {
            if ($node instanceof DOMElement) {
                $tagName = Str::lower($node->tagName);
                $class = Str::lower($node->getAttribute('class'));

                if (in_array($tagName, ['li', 'tr'], true) || Str::contains($class, 'views-row')) {
                    return $node;
                }
            }

            $node = $node->parentNode;
        }

        return null;
    }

    private function extractPublishedDate(string $text): ?string
    {
        if (preg_match('/(\d{2})\/(\d{2})\/(\d{4})/', $text, $matches) === 1) {
            return "{$matches[3]}-{$matches[1]}-{$matches[2]}";
        }

        return null;
    }

    private function matchesAny(string $text, array $needles): bool
    {
        $haystack = Str::lower($text);

        foreach ($needles as $needle) {
            if (Str::contains($haystack, Str::lower((string) $needle))) {
                return true;
            }
        }

        return false;
    }

    private function loadDom(string $html): DOMDocument
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $dom;
    }

    private function cleanText(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private function resolveUrl(string $baseUrl, string $href): string
    {
        $href = trim($href);

        if ($href === '') {
            return '';
        }

        if (Str::startsWith($href, ['http://', 'https://'])) {
            return $href;
        }

        $parts = parse_url($baseUrl);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return $href;
        }

        $origin = $parts['scheme'].'://'.$parts['host'];

        if (Str::startsWith($href, '//')) {
            return $parts['scheme'].':'.$href;
        }

        if (Str::startsWith($href, '/')) {
            return $origin.$href;
        }

        $path = $parts['path'] ?? '/';
        $directory = Str::contains($path, '/') ? Str::beforeLast($path, '/') : '';

        return rtrim($origin.'/'.$directory, '/').'/'.$href;
    }
}
