<?php

namespace App\Services\Procurement;

use App\Models\ProcurementNotice;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

class ProcurementNoticeIngestService
{
    public function ingestBatch(array $records): array
    {
        $created = 0;
        $updated = 0;

        foreach ($records as $record) {
            $normalized = $this->normalizeRecord($record);
            $existing = ProcurementNotice::query()->where('unique_key', $normalized['unique_key'])->first();

            if ($existing) {
                if ($existing->content_hash !== $normalized['content_hash']) {
                    $existing->update(Arr::except($normalized, ['first_seen_at']));
                    $updated++;
                } else {
                    $existing->update([
                        'last_seen_at' => $normalized['last_seen_at'],
                    ]);
                }

                continue;
            }

            ProcurementNotice::query()->create($normalized);
            $created++;
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'processed' => count($records),
        ];
    }

    public function normalizeRecord(array $record): array
    {
        $publishedOn = filled($record['published_on'] ?? null)
            ? Carbon::createFromFormat('Y-m-d', (string) $record['published_on'])->toDateString()
            : null;
        $noticeUrl = trim((string) $record['notice_url']);
        $uniqueKey = sha1(implode('|', [
            (string) $record['source_key'],
            $noticeUrl,
            trim((string) ($record['title'] ?? '')),
            (string) ($publishedOn ?? ''),
        ]));
        $contentHash = sha1(json_encode([
            'title' => (string) $record['title'],
            'published_on' => $publishedOn,
            'notice_url' => $noticeUrl,
            'document_url' => $record['document_url'] ?? null,
            'excerpt' => $record['excerpt'] ?? null,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $seenAt = now();

        return [
            'source_key' => (string) $record['source_key'],
            'municipality_name' => (string) $record['municipality_name'],
            'unique_key' => $uniqueKey,
            'content_hash' => $contentHash,
            'title' => trim((string) $record['title']),
            'published_on' => $publishedOn,
            'notice_url' => $noticeUrl,
            'document_url' => filled($record['document_url'] ?? null) ? trim((string) $record['document_url']) : null,
            'excerpt' => filled($record['excerpt'] ?? null) ? trim((string) $record['excerpt']) : null,
            'raw_payload' => is_array($record['raw_payload'] ?? null) ? $record['raw_payload'] : null,
            'first_seen_at' => $seenAt,
            'last_seen_at' => $seenAt,
        ];
    }
}
