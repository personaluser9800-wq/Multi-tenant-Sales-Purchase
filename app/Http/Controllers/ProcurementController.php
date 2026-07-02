<?php

namespace App\Http\Controllers;

use App\Helpers\DateHelper;
use App\Models\ProcurementNotice;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class ProcurementController extends Controller
{
    public function index(Request $request): View
    {
        $sourceKeys = array_keys(config('procurement-sources.sources', []));

        $filters = $request->validate([
            'source_key' => ['nullable', 'string', Rule::in($sourceKeys)],
            'from_date_bs' => ['nullable', 'regex:/^\d{4}-\d{2}-\d{2}$/'],
            'to_date_bs' => ['nullable', 'regex:/^\d{4}-\d{2}-\d{2}$/'],
        ]);

        $sourceKey = filled($filters['source_key'] ?? null) ? (string) $filters['source_key'] : null;
        $fromDateBs = filled($filters['from_date_bs'] ?? null) ? (string) $filters['from_date_bs'] : null;
        $toDateBs = filled($filters['to_date_bs'] ?? null) ? (string) $filters['to_date_bs'] : null;
        $hasSearched = $sourceKey !== null || $fromDateBs !== null || $toDateBs !== null;
        $fromDateAd = null;
        $toDateAd = null;

        if ($hasSearched) {
            try {
                [$fromDateAd, $toDateAd] = DateHelper::getAdRangeFromBsFilters($fromDateBs, $toDateBs);
            } catch (InvalidArgumentException $exception) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'from_date_bs' => $exception->getMessage(),
                        'to_date_bs' => $exception->getMessage(),
                    ]);
            }
        }

        $notices = $hasSearched
            ? ProcurementNotice::query()
                ->when($sourceKey, fn (Builder $query) => $query->where('source_key', $sourceKey))
                ->when($fromDateAd || $toDateAd, function (Builder $query) use ($fromDateAd, $toDateAd): void {
                    $query->where(function (Builder $query) use ($fromDateAd, $toDateAd): void {
                        $query->where(function (Builder $query) use ($fromDateAd, $toDateAd): void {
                            $query->whereNotNull('published_on')
                                ->when($fromDateAd, fn (Builder $query) => $query->whereDate('published_on', '>=', $fromDateAd))
                                ->when($toDateAd, fn (Builder $query) => $query->whereDate('published_on', '<=', $toDateAd));
                        })->orWhere(function (Builder $query) use ($fromDateAd, $toDateAd): void {
                            $query->whereNull('published_on')
                                ->when($fromDateAd, fn (Builder $query) => $query->whereDate('first_seen_at', '>=', $fromDateAd))
                                ->when($toDateAd, fn (Builder $query) => $query->whereDate('first_seen_at', '<=', $toDateAd));
                        });
                    });
                })
                ->orderByDesc('published_on')
                ->orderByDesc('first_seen_at')
                ->paginate(20)
                ->withQueryString()
            : new LengthAwarePaginator(
                [],
                0,
                20,
                1,
                ['path' => $request->url(), 'query' => $request->query()]
            );

        return view('procurement.index', [
            'notices' => $notices,
            'sources' => collect(config('procurement-sources.sources', []))
                ->map(fn (array $source, string $key) => [
                    'key' => $key,
                    'municipality_name' => $source['municipality_name'],
                ])
                ->values(),
            'filters' => [
                'source_key' => $sourceKey,
                'from_date_bs' => $fromDateBs,
                'to_date_bs' => $toDateBs,
            ],
            'hasSearched' => $hasSearched,
        ]);
    }
}
