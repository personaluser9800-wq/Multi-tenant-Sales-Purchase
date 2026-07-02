<?php

namespace App\Services\Procurement;

use Illuminate\Support\Str;

class ProcurementRelevanceService
{
    public function isRelevant(array $candidate): bool
    {
        if (($candidate['page_type'] ?? null) === 'procurement') {
            return true;
        }

        $haystack = Str::lower(
            trim(implode(' ', [
                (string) ($candidate['title'] ?? ''),
                (string) ($candidate['excerpt'] ?? ''),
                (string) ($candidate['row_text'] ?? ''),
                (string) ($candidate['context_heading'] ?? ''),
            ]))
        );

        foreach (config('procurement-sources.relevance_keywords', []) as $keyword) {
            if (Str::contains($haystack, Str::lower((string) $keyword))) {
                return true;
            }
        }

        return false;
    }
}
