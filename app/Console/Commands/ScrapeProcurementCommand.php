<?php

namespace App\Console\Commands;

use App\Services\Procurement\MunicipalProcurementScraper;
use App\Services\Procurement\ProcurementNoticeIngestService;
use Illuminate\Console\Command;

class ScrapeProcurementCommand extends Command
{
    protected $signature = 'procurement:scrape
        {--dry-run : Scrape notices without storing them}
        {--json : Output normalized notices as JSON}';

    protected $description = 'Scrape municipal procurement notices from configured sources.';

    public function handle(
        MunicipalProcurementScraper $scraper,
        ProcurementNoticeIngestService $ingest,
    ): int {
        $result = $scraper->scrapeAll();
        $notices = $result['notices'];
        $errors = $result['errors'];

        if ($this->option('json')) {
            $this->line(json_encode([
                'notices' => $notices,
                'errors' => $errors,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return $this->determineExitCode($notices, $errors);
        }

        $this->reportSourceErrors($errors);

        if ($this->option('dry-run')) {
            $this->info('Procurement scrape completed in dry-run mode.');
            $this->line('Notices found: '.count($notices));
            $this->line('Source errors: '.count($errors));

            return $this->determineExitCode($notices, $errors);
        }

        if ($notices === [] && $errors !== []) {
            $this->error('Procurement scrape failed for all configured sources. No notices were ingested.');

            return self::FAILURE;
        }

        $summary = $ingest->ingestBatch($notices);

        $this->info('Procurement scrape and ingest completed successfully.');
        $this->line('Processed: '.$summary['processed']);
        $this->line('Created: '.$summary['created']);
        $this->line('Updated: '.$summary['updated']);
        $this->line('Source errors: '.count($errors));

        return $this->determineExitCode($notices, $errors);
    }

    private function determineExitCode(array $notices, array $errors): int
    {
        return $notices === [] && $errors !== []
            ? self::FAILURE
            : self::SUCCESS;
    }

    private function reportSourceErrors(array $errors): void
    {
        foreach ($errors as $error) {
            $this->warn(sprintf(
                '[%s] %s',
                $error['source_key'] ?? 'unknown',
                $error['message'] ?? 'Unknown scrape error.'
            ));
        }
    }
}
