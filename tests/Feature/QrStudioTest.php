<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\Link;
use App\Models\QrCode;
use App\Models\QrTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class QrStudioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
    }

    public function test_static_qr_is_saved(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/qr', [
            'name' => 'Office WiFi',
            'type' => 'wifi',
            'content' => 'WIFI:T:WPA;S:Net;P:pass;;',
            'data' => json_encode(['ssid' => 'Net', 'password' => 'pass', 'encryption' => 'WPA']),
            'design' => json_encode(['dotsType' => 'dots', 'fg' => '#0f172a']),
        ])->assertRedirect(route('qr.index'));

        $this->assertDatabaseHas('qr_codes', [
            'user_id' => $user->id, 'type' => 'wifi', 'is_dynamic' => false, 'link_id' => null,
        ]);
    }

    public function test_dynamic_qr_creates_a_tracked_link(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/qr', [
            'name' => 'Promo',
            'type' => 'link',
            'is_dynamic' => '1',
            'content' => 'https://example.com/promo',
            'data' => json_encode(['url' => 'https://example.com/promo']),
            'design' => json_encode(['dotsType' => 'square']),
        ])->assertRedirect(route('qr.index'));

        $qr = QrCode::where('user_id', $user->id)->first();
        $this->assertTrue($qr->is_dynamic);
        $this->assertNotNull($qr->link_id);
        $this->assertDatabaseHas('links', [
            'id' => $qr->link_id, 'user_id' => $user->id, 'long_url' => 'https://example.com/promo',
        ]);
    }

    public function test_per_link_qr_binds_to_the_existing_link(): void
    {
        $user = User::factory()->create();
        $link = Link::create([
            'user_id' => $user->id,
            'domain_id' => Domain::where('is_default', true)->value('id'),
            'alias' => 'news',
            'long_url' => 'https://example.com/news',
            'type' => 'direct',
            'safety_status' => 'safe',
        ]);

        $this->actingAs($user)->get(route('links.qr', $link))->assertOk()->assertSee('tracked on the link');

        $before = $user->links()->count();
        $this->actingAs($user)->post('/qr', [
            'name' => 'News QR',
            'type' => 'link',
            'bound_link_id' => $link->id,
            'content' => 'http://localhost/news',
            'data' => json_encode(['url' => 'http://localhost/news']),
            'design' => json_encode(['dotsType' => 'rounded']),
        ])->assertRedirect(route('qr.index'));

        $this->assertDatabaseHas('qr_codes', ['user_id' => $user->id, 'link_id' => $link->id, 'is_dynamic' => true]);
        $this->assertSame($before, $user->links()->count()); // bound, so no new link minted
    }

    public function test_design_template_can_be_saved_and_deleted(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/qr/templates', [
            'name' => 'Emerald brand',
            'design' => json_encode(['dotsType' => 'extra-rounded', 'gradient' => true]),
        ])->assertOk()->assertJsonPath('name', 'Emerald brand');

        $tpl = QrTemplate::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('extra-rounded', $tpl->design['dotsType']);

        // Owner-only delete.
        $intruder = User::factory()->create();
        $this->actingAs($intruder)->deleteJson("/qr/templates/{$tpl->id}")->assertForbidden();

        $this->actingAs($user)->deleteJson("/qr/templates/{$tpl->id}")->assertOk();
        $this->assertDatabaseMissing('qr_templates', ['id' => $tpl->id]);
    }

    public function test_bulk_csv_generates_dynamic_tracked_codes(): void
    {
        $user = User::factory()->create();
        $csv = "url,name\nhttps://example.com/a, Campaign A\nhttps://example.com/b, Campaign B\nnot-a-url, skip me";

        $this->actingAs($user)->post('/qr/bulk', [
            'csv' => UploadedFile::fake()->createWithContent('codes.csv', $csv),
        ])->assertRedirect(route('qr.index'));

        // Header + invalid row skipped; 2 valid rows created as dynamic codes + tracked links.
        $this->assertSame(2, $user->qrCodes()->count());
        $this->assertSame(2, $user->links()->count());
        $this->assertSame(2, $user->qrCodes()->where('is_dynamic', true)->count());
    }

    public function test_nano_crypto_qr_is_saved_and_stays_selected(): void
    {
        $user = User::factory()->create();
        $address = 'nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr3';
        // 1.5 XNO in raw (1 XNO = 10^30 raw), as the builder writes it
        $content = "nano:{$address}?amount=1500000000000000000000000000000";

        $this->actingAs($user)->post('/qr', [
            'name' => 'Tip jar',
            'type' => 'crypto',
            'content' => $content,
            'data' => json_encode(['coin' => 'nano', 'address' => $address, 'amount' => '1.5']),
            'design' => json_encode(['dotsType' => 'square']),
        ])->assertRedirect(route('qr.index'));

        $qr = QrCode::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('crypto', $qr->type);
        $this->assertSame($content, $qr->content);
        $this->assertSame('nano', $qr->data['coin']);

        $this->actingAs($user)->get(route('qr.edit', $qr))
            ->assertOk()
            ->assertSee('value="nano" selected', false);
    }

    public function test_qr_list_uses_the_users_language(): void
    {
        $user = User::factory()->create(['settings' => ['locale' => 'es']]);

        // setLoaded() rather than addLines(): some of these keys end in a period, which addLines() treats as nesting.
        app('translator')->setLoaded(['*' => ['*' => ['es' => [
            'QR Codes' => 'Translated title',
            'Design branded QR codes for links, WiFi, vCards and more.' => 'Translated intro',
            'Bulk import' => 'Translated import',
            'Create QR code' => 'Translated create',
            'No QR codes yet' => 'Translated empty heading',
            'Create a branded, styled QR code with your logo, colors and a tracked destination.' => 'Translated empty text',
            'Create your first QR code' => 'Translated first code',
            ':type QR' => 'Translated QR (:type)',
            'Wifi' => 'Translated wifi',
            'Static' => 'Translated static',
            'Dynamic · :count scans' => 'Translated dynamic, :count',
            'Edit' => 'Translated edit',
            'Analytics' => 'Translated analytics',
            'Delete' => 'Translated delete',
            'Delete this QR code?' => 'Translated question',
            'Delete QR code' => 'Translated confirm',
        ]]]]);

        $this->actingAs($user)->get(route('qr.index'))
            ->assertOk()
            ->assertSee('<title>Translated title', false)
            ->assertSee('Translated title</h1>', false)
            ->assertSee('Translated intro')
            ->assertSee('Translated import')
            ->assertSee('Translated create')
            ->assertSee('Translated empty heading')
            ->assertSee('Translated empty text')
            ->assertSee('Translated first code');

        $link = Link::create([
            'user_id' => $user->id,
            'domain_id' => Domain::where('is_default', true)->value('id'),
            'alias' => 'promo',
            'long_url' => 'https://example.com/promo',
            'type' => 'direct',
            'safety_status' => 'safe',
            'clicks' => 1234,
        ]);
        QrCode::create(['user_id' => $user->id, 'type' => 'wifi', 'content' => 'WIFI:;', 'data' => [], 'design' => []]);
        QrCode::create(['user_id' => $user->id, 'name' => 'Promo', 'type' => 'link', 'is_dynamic' => true, 'link_id' => $link->id, 'content' => 'x', 'data' => [], 'design' => []]);

        $this->actingAs($user)->get(route('qr.index'))
            ->assertOk()
            ->assertSee('Translated QR (Translated wifi)')
            ->assertSee('Translated static')
            ->assertSee('Translated dynamic, 1,234')
            ->assertSee('Translated edit')
            ->assertSee('title="Translated analytics"', false)
            ->assertSee('title="Translated delete"', false)
            ->assertSee('data-confirm="Translated question"', false)
            ->assertSee('data-confirm-ok="Translated confirm"', false);
    }

    public function test_qr_studio_is_owner_only(): void
    {
        $owner = User::factory()->create();
        $qr = QrCode::create(['user_id' => $owner->id, 'type' => 'text', 'content' => 'hi', 'data' => [], 'design' => []]);
        $intruder = User::factory()->create();

        $this->actingAs($intruder)->get(route('qr.edit', $qr))->assertForbidden();
        $this->actingAs($intruder)->delete(route('qr.destroy', $qr))->assertForbidden();
    }
}
