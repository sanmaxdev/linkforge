<?php

namespace Tests\Feature;

use App\Models\BioPage;
use App\Models\Domain;
use App\Models\Link;
use App\Models\Plan;
use App\Models\User;
use App\Services\Linking\AliasGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Links and bio pages share /{alias}, so neither may take a path the other already uses. */
class AliasNamespaceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
        $this->owner = User::factory()->create();
        $this->other = User::factory()->create();
    }

    private function page(string $slug = 'alice', bool $published = true): BioPage
    {
        return $this->owner->bioPages()->create(['slug' => $slug, 'title' => 'Alice', 'is_published' => $published]);
    }

    private function link(User $user, string $alias, ?int $domainId = null): Link
    {
        return $user->links()->create([
            'domain_id' => $domainId ?? $this->defaultDomainId(),
            'alias' => $alias,
            'long_url' => 'https://example.com',
            'type' => 'direct',
            'safety_status' => 'safe',
        ]);
    }

    private function defaultDomainId(): int
    {
        return (int) Domain::where('is_default', true)->value('id');
    }

    public function test_a_link_cannot_take_over_another_users_bio_page(): void
    {
        $this->page();

        foreach (['alice', 'ALICE'] as $alias) {
            $this->actingAs($this->other)
                ->post('/links', ['long_url' => 'https://example.com', 'alias' => $alias])
                ->assertSessionHasErrors('alias');
        }

        $this->assertSame(0, $this->other->links()->count());
        $this->get('/alice')->assertOk()->assertSee('Alice');
    }

    public function test_an_unpublished_page_keeps_its_slug(): void
    {
        $this->page(published: false);

        $this->actingAs($this->other)
            ->post('/links', ['long_url' => 'https://example.com', 'alias' => 'alice'])
            ->assertSessionHasErrors('alias');
    }

    public function test_an_existing_link_cannot_be_renamed_onto_a_bio_page(): void
    {
        $this->page();
        $link = $this->link($this->other, 'mine');

        $this->actingAs($this->other)
            ->put("/links/{$link->id}", ['long_url' => 'https://example.com', 'alias' => 'alice', 'is_active' => 1])
            ->assertSessionHasErrors('alias');

        $this->assertSame('mine', $link->fresh()->alias);
    }

    public function test_the_api_refuses_a_bio_page_slug(): void
    {
        $this->page();
        $this->other->update(['plan_id' => Plan::where('slug', 'business')->value('id')]);
        Sanctum::actingAs($this->other->fresh());

        $this->postJson('/api/v1/links', ['long_url' => 'https://example.com', 'alias' => 'alice'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('alias');
    }

    public function test_a_bio_page_cannot_take_a_shared_links_alias(): void
    {
        $this->link($this->other, 'promo');

        $this->actingAs($this->owner)
            ->post('/bio', ['slug' => 'Promo', 'is_published' => 1])
            ->assertSessionHasErrors('slug');

        $page = $this->page();
        $this->actingAs($this->owner)
            ->put("/bio/{$page->id}", ['slug' => 'promo', 'is_published' => 1])
            ->assertSessionHasErrors('slug');
    }

    public function test_a_page_that_already_clashes_can_still_be_edited_and_is_reported(): void
    {
        $page = $this->page();
        $this->artisan('links:conflicts')->assertSuccessful();

        $this->link($this->other, 'alice');

        $this->actingAs($this->owner)
            ->put("/bio/{$page->id}", ['slug' => 'alice', 'title' => 'New title', 'is_published' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame('New title', $page->fresh()->title);

        $this->artisan('links:conflicts')->assertFailed();
    }

    public function test_a_customers_own_domain_only_checks_their_own_pages(): void
    {
        $this->page();
        $domain = Domain::create(['user_id' => $this->other->id, 'host' => 'go.other.test', 'status' => 'active']);
        $aliases = app(AliasGenerator::class);

        $this->assertNull($aliases->validateCustom('alice', $domain->id));

        $this->other->bioPages()->create(['slug' => 'bob', 'is_published' => true]);
        $this->assertNotNull($aliases->validateCustom('bob', $domain->id));

        // A link on someone else's private domain does not block a page either.
        $this->link($this->other, 'carol', $domain->id);
        $this->assertFalse($aliases->claimedByLink('carol', $this->owner->id));
        $this->assertTrue($aliases->claimedByLink('carol', $this->other->id));
    }
}
