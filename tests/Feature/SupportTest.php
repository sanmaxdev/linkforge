<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
    }

    public function test_support_index_and_create_render(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('support.index'))->assertOk()->assertSee('No tickets yet');
        $this->actingAs($user)->get(route('support.create'))->assertOk()->assertSee('New support ticket');
    }

    public function test_support_index_uses_translations(): void
    {
        $this->freezeTime();
        $user = User::factory()->create(['settings' => ['locale' => 'es']]);

        // setLoaded() rather than addLines(): some of these keys end in a period, which addLines() treats as nesting.
        app('translator')->setLoaded(['*' => ['*' => ['es' => [
            'Support' => 'Translated support',
            'Need a hand? Open a ticket and our team will get back to you.' => 'Translated intro',
            'New ticket' => 'Translated new ticket',
            'No tickets yet' => 'Translated empty heading',
            'When you need help, open a ticket and track the conversation here.' => 'Translated empty text',
            'Open your first ticket' => 'Translated first ticket',
            'Feature request' => 'Translated feature request',
            'updated :time' => ':time translated update',
            'New reply from support' => 'Translated new reply',
        ]]]]);

        $this->actingAs($user)->get(route('support.index'))
            ->assertOk()
            ->assertSee('<title>Translated support', false)
            ->assertSee('Translated support</h1>', false)
            ->assertSee('Translated intro')
            ->assertSee('Translated new ticket')
            ->assertSee('Translated empty heading')
            ->assertSee('Translated empty text')
            ->assertSee('Translated first ticket');

        $user->tickets()->create([
            'subject' => 'Bulk export', 'status' => 'answered', 'category' => 'feature',
            'last_reply_at' => now()->subHours(2), 'last_reply_by' => 'admin',
        ]);

        $this->actingAs($user)->get(route('support.index'))
            ->assertOk()
            ->assertSee('Translated feature request · hace 2 horas translated update')
            ->assertSee('title="Translated new reply"', false);
    }

    public function test_ticket_status_badge_uses_translations(): void
    {
        app()->setLocale('es');
        app('translator')->setLoaded(['*' => ['*' => ['es' => [
            'Open' => 'Translated open',
            'Answered' => 'Translated answered',
            'Closed' => 'Translated closed',
            'Unknown' => 'Translated unknown',
        ]]]]);

        foreach (['open', 'answered', 'closed', 'unknown'] as $status) {
            $this->view('partials.ticket-status', ['status' => $status])->assertSee("Translated {$status}");
        }
    }

    public function test_support_create_uses_translations(): void
    {
        $user = User::factory()->create(['settings' => ['locale' => 'es']]);

        $translator = app('translator');
        $translator->load('*', '*', 'es');
        $translator->addLines([
            '*.New ticket' => 'Translated ticket title',
            '*.New support ticket' => 'Translated ticket heading',
            '*.Subject' => 'Translated subject',
            '*.Briefly, what do you need help with?' => 'Translated subject prompt',
            '*.Feature request' => 'Translated feature request',
            '*.Normal' => 'Translated normal priority',
            '*.Submit ticket' => 'Translated submit button',
        ], 'es');

        $this->actingAs($user)->get(route('support.create'))
            ->assertOk()
            ->assertSee('Translated ticket title')
            ->assertSee('Translated ticket heading')
            ->assertSee('Translated subject')
            ->assertSee('placeholder="Translated subject prompt"', false)
            ->assertSee('Translated feature request')
            ->assertSee('Translated normal priority')
            ->assertSee('Translated submit button');
    }

    public function test_support_show_uses_translations(): void
    {
        $this->freezeTime();
        $user = User::factory()->create(['settings' => ['locale' => 'es']]);
        $ticket = $user->tickets()->create([
            'subject' => 'Bulk export', 'status' => 'open', 'category' => 'feature',
        ]);
        $ticket->forceFill(['created_at' => now()->subHours(2)])->save();

        // setLoaded() rather than addLines(): some of these keys end in a period, which addLines() treats as nesting.
        app('translator')->setLoaded(['*' => ['*' => ['es' => [
            'Ticket #:id' => 'Translated ticket #:id',
            'All tickets' => 'Translated all tickets',
            'Feature request' => 'Translated feature request',
            'opened :time' => ':time translated opened',
            'This ticket is closed. Replying will reopen it.' => 'Translated closed notice',
            'Write a reply...' => 'Translated reply placeholder',
            'Close ticket' => 'Translated close ticket',
            'Send reply' => 'Translated send reply',
        ]]]]);

        $this->actingAs($user)->get(route('support.show', $ticket))
            ->assertOk()
            ->assertSee("<title>Translated ticket #{$ticket->id}", false)
            ->assertSee("Translated ticket #{$ticket->id}</h1>", false)
            ->assertSee('Translated all tickets')
            ->assertSee('Translated feature request · hace 2 horas translated opened')
            ->assertSee('placeholder="Translated reply placeholder"', false)
            ->assertSee('Translated close ticket')
            ->assertSee('Translated send reply');

        $ticket->update(['status' => 'closed']);

        $this->actingAs($user)->get(route('support.show', $ticket))
            ->assertOk()
            ->assertSee('Translated closed notice')
            ->assertDontSee('Translated close ticket');
    }

    public function test_user_can_open_a_ticket(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('support.store'), [
            'subject' => 'Cannot create links', 'category' => 'technical', 'priority' => 'high', 'message' => 'It fails with an error.',
        ])->assertRedirect();

        $ticket = Ticket::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('open', $ticket->status);
        $this->assertSame('high', $ticket->priority);
        $this->assertSame(1, $ticket->messages()->count());
        $this->assertDatabaseHas('ticket_messages', ['ticket_id' => $ticket->id, 'author_role' => 'user', 'body' => 'It fails with an error.']);
    }

    public function test_ticket_is_owner_only(): void
    {
        $ticket = User::factory()->create()->tickets()->create(['subject' => 'Mine', 'status' => 'open', 'last_reply_by' => 'user']);
        $intruder = User::factory()->create();

        $this->actingAs($intruder)->get(route('support.show', $ticket))->assertForbidden();
        $this->actingAs($intruder)->post(route('support.reply', $ticket), ['message' => 'sneaky'])->assertForbidden();
    }

    public function test_full_conversation_flow_and_status_transitions(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('support.store'), ['subject' => 'Help me', 'category' => 'general', 'priority' => 'normal', 'message' => 'First message']);
        $ticket = Ticket::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('open', $ticket->status);

        // Staff reply -> answered + audited.
        $this->actingAs($admin)->post(route('admin.tickets.reply', $ticket), ['message' => 'Here is how'])->assertRedirect();
        $this->assertSame('answered', $ticket->fresh()->status);
        $this->assertDatabaseHas('ticket_messages', ['ticket_id' => $ticket->id, 'author_role' => 'admin']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'ticket.reply', 'user_id' => $admin->id]);

        // Customer reply -> reopens.
        $this->actingAs($user)->post(route('support.reply', $ticket), ['message' => 'Still stuck'])->assertRedirect();
        $this->assertSame('open', $ticket->fresh()->status);
        $this->assertSame(3, $ticket->messages()->count());

        // Customer closes.
        $this->actingAs($user)->post(route('support.close', $ticket))->assertRedirect();
        $this->assertSame('closed', $ticket->fresh()->status);
    }

    public function test_admin_tickets_require_admin_and_support_status_priority_update(): void
    {
        $ticket = User::factory()->create()->tickets()->create(['subject' => 'Need help here', 'status' => 'open', 'last_reply_by' => 'user']);

        $this->actingAs(User::factory()->create())->get(route('admin.tickets'))->assertForbidden();

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.tickets'))->assertOk()->assertSee('Need help here');
        $this->actingAs($admin)->get(route('admin.tickets.show', $ticket))->assertOk()->assertSee('Need help here');

        $this->actingAs($admin)->put(route('admin.tickets.update', $ticket), ['status' => 'closed', 'priority' => 'low'])->assertRedirect();
        $ticket->refresh();
        $this->assertSame('closed', $ticket->status);
        $this->assertSame('low', $ticket->priority);
    }
}
