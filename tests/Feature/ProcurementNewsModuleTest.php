<?php

namespace Tests\Feature;

use App\Helpers\DateHelper;
use App\Models\ProcurementNotice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProcurementNewsModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_procurement_navigation_and_dashboard_widget_are_hidden_when_module_is_disabled(): void
    {
        /** @var User $user */
        $user = User::factory()->create();

        ProcurementNotice::query()->create([
            'source_key' => 'biratnagar',
            'municipality_name' => 'Biratnagar Metropolitan City',
            'unique_key' => sha1('disabled'),
            'content_hash' => sha1('disabled'),
            'title' => 'à¤¬à¥‹à¤²à¤ªà¤¤à¥à¤° à¤†à¤µà¥à¤¹à¤¾à¤¨à¤•à¥‹ à¤¸à¥‚à¤šà¤¨à¤¾',
            'published_on' => '2026-04-07',
            'notice_url' => 'https://example.test/bid-notice',
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Procurement')
            ->assertDontSee('à¤¬à¥‹à¤²à¤ªà¤¤à¥à¤° à¤†à¤µà¥à¤¹à¤¾à¤¨à¤•à¥‹ à¤¸à¥‚à¤šà¤¨à¤¾');

        $this->actingAs($user)
            ->get(route('procurement.index'))
            ->assertForbidden()
            ->assertSee('not enabled');
    }

    public function test_procurement_page_requires_filters_and_is_not_shown_on_dashboard(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['procurement_news']);

        ProcurementNotice::query()->create([
            'source_key' => 'urlabari',
            'municipality_name' => 'Urlabari Municipality',
            'unique_key' => sha1('enabled'),
            'content_hash' => sha1('enabled'),
            'title' => 'E-BID invitation for river material extraction',
            'published_on' => '2026-04-09',
            'notice_url' => 'https://example.test/urlabari-ebid',
            'document_url' => 'https://example.test/urlabari-ebid.pdf',
            'excerpt' => 'Urlabari procurement detail with e-bid and supplier selection information.',
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Procurement')
            ->assertDontSee('Urlabari Municipality')
            ->assertDontSee('E-BID invitation for river material extraction');

        $this->actingAs($user)
            ->get(route('procurement.index'))
            ->assertOk()
            ->assertSee('Procurement Notices')
            ->assertSee('Pick a Nepali date range and click Search to load procurement notices.')
            ->assertDontSee('Open Notice')
            ->assertDontSee('Open PDF')
            ->assertDontSee('E-BID invitation for river material extraction');
    }

    public function test_procurement_page_filters_by_nepali_date_range_and_municipality(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['procurement_news']);

        ProcurementNotice::query()->create([
            'source_key' => 'biratnagar',
            'municipality_name' => 'Biratnagar Metropolitan City',
            'unique_key' => sha1('biratnagar'),
            'content_hash' => sha1('biratnagar'),
            'title' => 'à¤¬à¥‹à¤²à¤ªà¤¤à¥à¤° à¤†à¤µà¥à¤¹à¤¾à¤¨à¤•à¥‹ à¤¸à¥‚à¤šà¤¨à¤¾',
            'published_on' => '2026-04-07',
            'notice_url' => 'https://example.test/biratnagar',
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ]);

        ProcurementNotice::query()->create([
            'source_key' => 'belbari',
            'municipality_name' => 'Belbari Municipality',
            'unique_key' => sha1('belbari'),
            'content_hash' => sha1('belbari'),
            'title' => 'à¤¸à¤®à¥à¤à¥Œà¤¤à¤¾ à¤—à¤°à¥à¤¨ à¤†à¤‰à¤¨à¥‡ à¤¸à¤®à¥à¤¬à¤¨à¥à¤§à¤®à¤¾ à¤¸à¥‚à¤šà¤¨à¤¾',
            'published_on' => '2026-04-18',
            'notice_url' => 'https://example.test/belbari',
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ]);

        $fromDateBs = DateHelper::adToBs('2026-04-15');
        $toDateBs = DateHelper::adToBs('2026-04-20');

        $this->actingAs($user)
            ->get(route('procurement.index', [
                'source_key' => 'belbari',
                'from_date_bs' => $fromDateBs,
                'to_date_bs' => $toDateBs,
            ]))
            ->assertOk()
            ->assertSee('à¤¸à¤®à¥à¤à¥Œà¤¤à¤¾ à¤—à¤°à¥à¤¨ à¤†à¤‰à¤¨à¥‡ à¤¸à¤®à¥à¤¬à¤¨à¥à¤§à¤®à¤¾ à¤¸à¥‚à¤šà¤¨à¤¾')
            ->assertSee('Open Notice')
            ->assertDontSee('à¤¬à¥‹à¤²à¤ªà¤¤à¥à¤° à¤†à¤µà¥à¤¹à¤¾à¤¨à¤•à¥‹ à¤¸à¥‚à¤šà¤¨à¤¾');
    }

    private function enableModules(User $user, array $modules): void
    {
        DB::table('tenant_modules')->insert(
            collect($modules)
                ->unique()
                ->map(fn (string $module) => [
                    'tenant_id' => $user->tenant_id,
                    'module_key' => $module,
                    'created_at' => now(),
                    'updated_at' => now(),
                ])
                ->all()
        );
    }
}
