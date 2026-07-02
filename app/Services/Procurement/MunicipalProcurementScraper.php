<?php

namespace App\Services\Procurement;

use App\Services\Procurement\Parsers\MunicipalProcurementParser;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Str;
use Throwable;

class MunicipalProcurementScraper
{
    public function __construct(
        private readonly HttpFactory $http,
        private readonly ProcurementDetailExtractor $details,
        private readonly ProcurementRelevanceService $relevance,
        private readonly MunicipalProcurementParser $parser,
    ) {}

    public function scrapeAll(): array
    {
        $notices = [];
        $errors = [];

        foreach (config('procurement-sources.sources', []) as $sourceKey => $source) {
            try {
                $notices = array_merge($notices, $this->scrapeSource((string) $sourceKey, $source));
            } catch (Throwable $exception) {
                $errors[] = [
                    'source_key' => (string) $sourceKey,
                    'message' => $exception->getMessage(),
                ];
            }
        }

        return [
            'notices' => collect($notices)
                ->unique(fn (array $notice) => $notice['source_key'].'|'.$notice['notice_url'])
                ->values()
                ->all(),
            'errors' => $errors,
        ];
    }

    private function scrapeSource(string $sourceKey, array $source): array
    {
        $candidates = collect();

        foreach ($source['pages'] ?? [] as $page) {
            $response = $this->client()->get($page['url']);
            $response->throw();

            $parsed = $this->parser->parse($source, $page, $response->body());
            $candidates = $candidates->merge(
                collect($parsed)
                    ->take((int) config('procurement-sources.max_candidates_per_page', 8))
                    ->all()
            );
        }

        return $candidates
            ->unique(fn (array $candidate) => $candidate['notice_url'].'|'.$candidate['title'])
            ->filter(fn (array $candidate) => $this->relevance->isRelevant($candidate))
            ->map(fn (array $candidate) => $this->normalizeCandidate($sourceKey, $source, $candidate))
            ->values()
            ->all();
    }

    private function normalizeCandidate(string $sourceKey, array $source, array $candidate): array
    {
        $documentUrl = null;
        $excerpt = null;
        $publishedOn = $candidate['published_on'] ?? null;
        $noticeUrl = (string) $candidate['notice_url'];

        if (Str::endsWith(Str::lower($noticeUrl), '.pdf')) {
            $documentUrl = $noticeUrl;
        } elseif ($this->isSameDomain((string) $source['base_url'], $noticeUrl)) {
            try {
                $response = $this->client()->get($noticeUrl);
                $response->throw();
                $details = $this->details->extract($response->body(), (string) $source['base_url']);
                $documentUrl = $details['document_url'] ?? null;
                $excerpt = $details['excerpt'] ?? null;
                $publishedOn ??= $details['published_on'] ?? null;
            } catch (Throwable) {
                // Keep the list-page payload when the detail page is temporarily unavailable.
            }
        }

        return [
            'source_key' => $sourceKey,
            'municipality_name' => (string) $source['municipality_name'],
            'title' => (string) $candidate['title'],
            'published_on' => $publishedOn,
            'notice_url' => $noticeUrl,
            'document_url' => $documentUrl,
            'excerpt' => $excerpt,
            'raw_payload' => $candidate,
        ];
    }

    private function client()
    {
        return $this->http
            ->timeout((int) config('procurement-sources.http.timeout', 20))
            ->retry(2, 500)
            ->withHeaders([
                'User-Agent' => (string) config('procurement-sources.http.user_agent', 'LedgerApp Procurement Bot/1.0'),
                'Accept-Language' => 'en-US,en;q=0.9,ne;q=0.8',
            ]);
    }

    private function isSameDomain(string $baseUrl, string $url): bool
    {
        $baseHost = parse_url($baseUrl, PHP_URL_HOST);
        $urlHost = parse_url($url, PHP_URL_HOST);

        return is_string($baseHost) && is_string($urlHost) && $baseHost === $urlHost;
    }
}
