<?php

namespace Tests\Feature;

use App\Services\Procurement\MunicipalProcurementScraper;
use App\Services\Procurement\ProcurementNoticeIngestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schedule;
use Tests\TestCase;

class ProcurementScraperTest extends TestCase
{
    use RefreshDatabase;

    public function test_scraper_extracts_procurement_notices_from_all_four_source_fixtures(): void
    {
        $this->configureFakeSources();
        $this->fakeHttpFixtures();

        $result = app(MunicipalProcurementScraper::class)->scrapeAll();

        $this->assertCount(8, $result['notices']);
        $this->assertCount(0, $result['errors']);
        $this->assertSame(
            [
                'Belbari Municipality',
                'Biratnagar Metropolitan City',
                'Sundarharaicha Municipality',
                'Urlabari Municipality',
            ],
            collect($result['notices'])->pluck('municipality_name')->unique()->sort()->values()->all()
        );

        $belbari = collect($result['notices'])->firstWhere('source_key', 'belbari');
        $this->assertNotNull($belbari);
        $this->assertNull($belbari['document_url']);
    }

    public function test_scrape_command_dry_run_does_not_store_rows(): void
    {
        $this->configureFakeSources();
        $this->fakeHttpFixtures();

        $this->artisan('procurement:scrape --dry-run')
            ->expectsOutputToContain('dry-run mode')
            ->assertExitCode(0);

        $this->assertDatabaseCount('procurement_notices', 0);
    }

    public function test_scrape_command_outputs_normalized_json(): void
    {
        $this->configureFakeSources();
        $this->fakeHttpFixtures();

        Artisan::call('procurement:scrape', ['--json' => true]);
        $output = Artisan::output();

        $this->assertStringContainsString('"notices"', $output);
        $this->assertStringContainsString('Biratnagar Metropolitan City', $output);
        $this->assertDatabaseCount('procurement_notices', 0);
    }

    public function test_scrape_command_stores_rows_by_default(): void
    {
        $this->configureFakeSources();
        $this->fakeHttpFixtures();

        $this->artisan('procurement:scrape')
            ->expectsOutputToContain('ingest completed successfully')
            ->assertExitCode(0);

        $this->assertDatabaseCount('procurement_notices', 8);
    }

    public function test_scrape_command_fails_when_all_sources_error_and_no_notices_are_found(): void
    {
        $this->configureFakeSources();

        Http::fake(fn () => throw new ConnectionException('Connection timed out'));

        $this->artisan('procurement:scrape --dry-run')
            ->expectsOutputToContain('Procurement scrape completed in dry-run mode.')
            ->expectsOutputToContain('Connection timed out')
            ->expectsOutputToContain('Notices found: 0')
            ->expectsOutputToContain('Source errors: 4')
            ->assertExitCode(1);
    }

    public function test_procurement_scrape_is_registered_in_the_laravel_scheduler(): void
    {
        $event = collect(Schedule::events())
            ->first(fn ($scheduledEvent) => str_contains($scheduledEvent->command, 'procurement:scrape'));

        $this->assertNotNull($event);
        $this->assertSame(config('app.timezone'), $event->timezone);
        [$hour, $minute] = explode(':', (string) config('procurement-sources.scheduler.time', '02:15'));

        $this->assertSame(sprintf('%d %d * * *', (int) $minute, (int) $hour), $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_ingest_updates_existing_notice_instead_of_creating_duplicates(): void
    {
        $summary = app(ProcurementNoticeIngestService::class)->ingestBatch([
            [
                'source_key' => 'biratnagar',
                'municipality_name' => 'Biratnagar Metropolitan City',
                'title' => 'बोलपत्र आव्हानको सूचना',
                'published_on' => '2026-04-07',
                'notice_url' => 'https://biratnagar.test/en/content/bid',
                'document_url' => null,
                'excerpt' => 'First version',
                'raw_payload' => ['version' => 1],
            ],
        ]);

        $this->assertSame(1, $summary['created']);

        $summary = app(ProcurementNoticeIngestService::class)->ingestBatch([
            [
                'source_key' => 'biratnagar',
                'municipality_name' => 'Biratnagar Metropolitan City',
                'title' => 'बोलपत्र आव्हानको सूचना',
                'published_on' => '2026-04-07',
                'notice_url' => 'https://biratnagar.test/en/content/bid',
                'document_url' => 'https://biratnagar.test/files/bid.pdf',
                'excerpt' => 'Updated version',
                'raw_payload' => ['version' => 2],
            ],
        ]);

        $this->assertSame(1, $summary['updated']);
        $this->assertDatabaseCount('procurement_notices', 1);
        $this->assertDatabaseHas('procurement_notices', [
            'source_key' => 'biratnagar',
            'document_url' => 'https://biratnagar.test/files/bid.pdf',
        ]);
    }

    public function test_procurement_api_rejects_requests_without_token(): void
    {
        config()->set('procurement-sources.ingest_token', 'secret-token');

        $this->postJson('/api/procurement-updates', [
            'notices' => [],
        ])->assertUnauthorized();
    }

    public function test_procurement_api_ingests_a_valid_batch(): void
    {
        config()->set('procurement-sources.ingest_token', 'secret-token');

        $this->withHeader('Authorization', 'Bearer secret-token')
            ->postJson('/api/procurement-updates', [
                'notices' => [
                    [
                        'source_key' => 'urlabari',
                        'municipality_name' => 'Urlabari Municipality',
                        'title' => 'E-BID invitation for river material extraction',
                        'published_on' => '2026-04-09',
                        'notice_url' => 'https://urlabari.test/content/ebid',
                        'document_url' => 'https://urlabari.test/files/ebid.pdf',
                        'excerpt' => 'Urlabari procurement detail.',
                        'raw_payload' => ['fixture' => true],
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('summary.created', 1);

        $this->assertDatabaseHas('procurement_notices', [
            'source_key' => 'urlabari',
            'title' => 'E-BID invitation for river material extraction',
        ]);
    }

    private function configureFakeSources(): void
    {
        config()->set('procurement-sources.sources', [
            'biratnagar' => [
                'municipality_name' => 'Biratnagar Metropolitan City',
                'base_url' => 'https://biratnagar.test',
                'pages' => [
                    ['type' => 'procurement', 'url' => 'https://biratnagar.test/procurement'],
                    ['type' => 'news', 'url' => 'https://biratnagar.test/news'],
                ],
            ],
            'sundarharaicha' => [
                'municipality_name' => 'Sundarharaicha Municipality',
                'base_url' => 'https://sundarharaicha.test',
                'pages' => [
                    ['type' => 'procurement', 'url' => 'https://sundarharaicha.test/procurement'],
                    ['type' => 'news', 'url' => 'https://sundarharaicha.test/news'],
                ],
            ],
            'urlabari' => [
                'municipality_name' => 'Urlabari Municipality',
                'base_url' => 'https://urlabari.test',
                'pages' => [
                    ['type' => 'procurement', 'url' => 'https://urlabari.test/procurement'],
                    ['type' => 'news', 'url' => 'https://urlabari.test/news'],
                ],
            ],
            'belbari' => [
                'municipality_name' => 'Belbari Municipality',
                'base_url' => 'https://belbari.test',
                'pages' => [
                    ['type' => 'procurement', 'url' => 'https://belbari.test/procurement'],
                    ['type' => 'news', 'url' => 'https://belbari.test/news'],
                ],
            ],
        ]);
    }

    private function fakeHttpFixtures(): void
    {
        Http::fake([
            'https://biratnagar.test/procurement' => Http::response($this->fixture('biratnagar-procurement.html')),
            'https://biratnagar.test/news' => Http::response($this->fixture('biratnagar-news.html')),
            'https://biratnagar.test/en/content/biratnagar-bid-notice' => Http::response($this->fixture('biratnagar-detail.html')),
            'https://biratnagar.test/en/content/biratnagar-ppp-invitation' => Http::response($this->fixture('biratnagar-detail.html')),
            'https://sundarharaicha.test/procurement' => Http::response($this->fixture('sundarharaicha-procurement.html')),
            'https://sundarharaicha.test/news' => Http::response($this->fixture('sundarharaicha-news.html')),
            'https://sundarharaicha.test/content/sundarharaicha-ebid' => Http::response($this->fixture('sundarharaicha-detail.html')),
            'https://sundarharaicha.test/content/sundarharaicha-supplier-selection' => Http::response($this->fixture('sundarharaicha-detail.html')),
            'https://urlabari.test/procurement' => Http::response($this->fixture('urlabari-procurement.html')),
            'https://urlabari.test/news' => Http::response($this->fixture('urlabari-news.html')),
            'https://urlabari.test/content/urlabari-ebid-invitation?language=en' => Http::response($this->fixture('urlabari-detail.html')),
            'https://urlabari.test/content/urlabari-supplier-selection?language=en' => Http::response($this->fixture('urlabari-detail.html')),
            'https://belbari.test/procurement' => Http::response($this->fixture('belbari-procurement.html')),
            'https://belbari.test/news' => Http::response($this->fixture('belbari-news.html')),
            'https://belbari.test/ne/content/belbari-digital-bid' => Http::response($this->fixture('belbari-detail.html')),
            'https://belbari.test/ne/content/belbari-contract-notice' => Http::response($this->fixture('belbari-detail.html')),
        ]);
    }

    private function fixture(string $name): string
    {
        return file_get_contents(base_path('tests/Fixtures/Procurement/'.$name));
    }
}
