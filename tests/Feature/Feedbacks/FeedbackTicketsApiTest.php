<?php

namespace Tests\Feature\Feedbacks;

use App\Models\User;
use HafizRuslan\Feedbacks\Models\Feedback;
use HafizRuslan\Feedbacks\Models\FeedbackTicket;
use HafizRuslan\Feedbacks\Models\FeedbackWebsite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Passport;
use Tests\TestCase;

class FeedbackTicketsApiTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = '/api/feedbacks/v1/admin';

    private User $user;

    private FeedbackWebsite $website;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->website = FeedbackWebsite::create(['user_id' => $this->user->id, 'name' => 'Kopi', 'url' => 'https://kopi.example.com']);
    }

    private function feedback(string $message = 'Button broken', ?FeedbackWebsite $website = null): Feedback
    {
        return ($website ?? $this->website)->feedbacks()->create(['message' => $message]);
    }

    private function actAs(string $tokenName): void
    {
        $this->artisan('passport:client', ['--personal' => true, '--name' => 'PAT', '--provider' => 'users']);
        $token = $this->user->createToken($tokenName)->token;

        Passport::actingAs($this->user);
        $this->user->withAccessToken(new AccessToken([
            'oauth_access_token_id' => $token->id,
            'oauth_user_id'         => $this->user->id,
            'oauth_scopes'          => [],
        ]));
    }

    private function createTicket(array $feedbackIds, array $extra = [])
    {
        return $this->postJson(self::ADMIN.'/tickets', ['feedback_ids' => $feedbackIds, 'title' => 'Fix the button', ...$extra]);
    }

    public function test_feedback_becomes_a_ticket_and_walks_every_stage_to_closed()
    {
        $a = $this->feedback();
        $b = $this->feedback('Same button, again');
        Passport::actingAs($this->user);

        $ticket = $this->createTicket([$a->id, $b->id], ['priority' => 'high'])->assertCreated()
            ->assertJsonPath('data.stage', 'analyze')
            ->assertJsonPath('data.priority', 'high')
            ->assertJsonPath('data.next_stages', ['fix', 'cancelled'])
            ->assertJsonCount(2, 'data.feedbacks')
            ->json('data');
        $id = $ticket['id'];

        $this->assertSame(['ticket', 'ticket'], Feedback::orderBy('id')->pluck('status')->all());
        $this->assertNotNull($a->refresh()->read_at);
        $this->getJson(self::ADMIN.'/feedbacks?status=ticket')->assertJsonPath('total', 2);
        $this->getJson(self::ADMIN.'/feedbacks?status=open')->assertJsonPath('total', 2);
        $this->getJson(self::ADMIN.'/websites')->assertJsonPath('data.0.new_count', 0)->assertJsonPath('data.0.open_count', 2);

        $this->patchJson(self::ADMIN."/tickets/{$id}", ['analysis' => 'CSS sets white on white', 'fix_plan' => 'Drop the override'])->assertOk();

        $this->postJson(self::ADMIN."/tickets/{$id}/stage", ['stage' => 'test'])->assertUnprocessable()
            ->assertJsonPath('next_stages', ['fix', 'cancelled']);
        $this->postJson(self::ADMIN."/tickets/{$id}/stage", ['stage' => 'fix'])->assertOk();
        $this->patchJson(self::ADMIN."/tickets/{$id}", ['branch' => 'fix/button'])->assertOk();
        $this->postJson(self::ADMIN."/tickets/{$id}/stage", ['stage' => 'test'])->assertOk();

        // Failed tests send it back to fix, and the old result is cleared.
        $this->patchJson(self::ADMIN."/tickets/{$id}", ['test_status' => 'failed', 'test_notes' => '1 failing'])->assertOk();
        $this->postJson(self::ADMIN."/tickets/{$id}/stage", ['stage' => 'ready'])->assertUnprocessable();
        $this->postJson(self::ADMIN."/tickets/{$id}/stage", ['stage' => 'fix', 'note' => 'Tests failed'])->assertOk()
            ->assertJsonPath('data.test_status', null);
        $this->postJson(self::ADMIN."/tickets/{$id}/stage", ['stage' => 'test'])->assertOk();
        $this->patchJson(self::ADMIN."/tickets/{$id}", ['test_status' => 'passed'])->assertOk();
        $this->postJson(self::ADMIN."/tickets/{$id}/stage", ['stage' => 'ready'])->assertOk();

        // Deploy needs the owner's confirmation first.
        $this->postJson(self::ADMIN."/tickets/{$id}/stage", ['stage' => 'deployed'])->assertUnprocessable();
        $this->postJson(self::ADMIN."/tickets/{$id}/confirm-deploy")->assertOk();
        $this->postJson(self::ADMIN."/tickets/{$id}/stage", ['stage' => 'deployed'])->assertOk();
        $this->patchJson(self::ADMIN."/tickets/{$id}", ['deploy_ref' => 'abc123'])->assertOk();
        $this->postJson(self::ADMIN."/tickets/{$id}/notes", ['body' => 'Checked on my phone'])->assertCreated();

        $data = $this->postJson(self::ADMIN."/tickets/{$id}/stage", ['stage' => 'closed', 'note' => 'Button readable on mobile now.'])
            ->assertOk()->json('data');
        $this->assertNotNull($data['deployed_at']);
        $this->assertNotNull($data['closed_at']);
        $this->assertSame(
            ['created', 'updated', 'stage', 'updated', 'stage', 'updated', 'stage', 'stage', 'updated', 'stage', 'deploy_confirmed', 'stage', 'updated', 'note', 'stage'],
            array_column($data['events'], 'type'),
        );
        $this->assertSame(['owner'], array_values(array_unique(array_column($data['events'], 'actor'))));

        $this->assertSame(['resolved', 'resolved'], Feedback::orderBy('id')->pluck('status')->all());
        $this->assertSame('Button readable on mobile now.', $a->refresh()->resolution_note);
        $this->getJson(self::ADMIN.'/tickets?stage=open')->assertJsonPath('total', 0);
        $this->getJson(self::ADMIN.'/tickets?stage=closed')->assertJsonPath('total', 1)->assertJsonPath('data.0.feedbacks_count', 2);

        // Reopening brings the feedback back into the ticket.
        $this->postJson(self::ADMIN."/tickets/{$id}/stage", ['stage' => 'analyze'])->assertOk();
        $this->assertSame('ticket', $a->refresh()->status);
        $this->assertNull($a->resolved_at);
    }

    public function test_claude_token_cannot_confirm_a_deploy_and_is_logged_as_claude()
    {
        $feedback = $this->feedback();
        $this->actAs('claude-feedback-fixer');

        $id = $this->createTicket([$feedback->id])->assertCreated()->assertJsonPath('data.events.0.actor', 'claude')->json('data.id');
        $ticket = FeedbackTicket::find($id);
        $ticket->update(['stage' => 'ready', 'test_status' => 'passed']);

        $this->postJson(self::ADMIN."/tickets/{$id}/confirm-deploy")->assertForbidden();
        $this->postJson(self::ADMIN."/tickets/{$id}/stage", ['stage' => 'deployed'])->assertUnprocessable();
        $this->assertNull($ticket->refresh()->deploy_confirmed_at);

        // The owner's own login can.
        $this->actAs('appToken');
        $this->postJson(self::ADMIN."/tickets/{$id}/confirm-deploy")->assertOk()->assertJsonPath('data.events.1.actor', 'owner');

        // Going back to fix withdraws the confirmation.
        $this->postJson(self::ADMIN."/tickets/{$id}/stage", ['stage' => 'fix'])->assertOk()->assertJsonPath('data.deploy_confirmed_at', null);
    }

    public function test_feedback_status_dismiss_cancel_attach_detach_and_delete()
    {
        $a = $this->feedback();
        $b = $this->feedback('Another');
        $spam = $this->feedback('Buy cheap pills');
        $elsewhere = $this->feedback('Other site', FeedbackWebsite::create(['user_id' => $this->user->id, 'name' => 'Teh']));
        Passport::actingAs($this->user);

        $this->patchJson(self::ADMIN."/feedbacks/{$spam->id}/status", ['status' => 'dismissed', 'note' => 'Spam'])->assertOk()
            ->assertJsonPath('data.status', 'dismissed');
        $this->patchJson(self::ADMIN."/feedbacks/{$spam->id}/status", ['status' => 'ticket'])->assertUnprocessable();
        $this->getJson(self::ADMIN.'/feedbacks?status=dismissed')->assertJsonPath('total', 1);

        $this->createTicket([$a->id, $elsewhere->id])->assertUnprocessable();
        $id = $this->createTicket([$a->id])->assertCreated()->json('data.id');
        $this->postJson(self::ADMIN."/tickets/{$id}/feedbacks", ['feedback_ids' => [$elsewhere->id]])->assertUnprocessable();
        $this->postJson(self::ADMIN."/tickets/{$id}/feedbacks", ['feedback_ids' => [$b->id]])->assertOk()->assertJsonCount(2, 'data.feedbacks');
        $this->getJson(self::ADMIN."/feedbacks/{$b->id}")->assertJsonPath('data.ticket.id', $id);

        $this->deleteJson(self::ADMIN."/tickets/{$id}/feedbacks/{$b->id}")->assertOk()->assertJsonCount(1, 'data.feedbacks');
        $this->assertSame('new', $b->refresh()->status);
        $this->assertNull($b->ticket_id);

        $this->postJson(self::ADMIN."/tickets/{$id}/stage", ['stage' => 'cancelled', 'note' => "Won't fix"])->assertOk();
        $this->assertSame('dismissed', $a->refresh()->status);
        $this->assertSame("Won't fix", $a->resolution_note);

        $this->postJson(self::ADMIN."/tickets/{$id}/stage", ['stage' => 'analyze'])->assertOk();
        $this->assertSame('ticket', $a->refresh()->status);
        $this->deleteJson(self::ADMIN."/tickets/{$id}")->assertOk();
        $this->assertSame('new', $a->refresh()->status);
        $this->assertNull($a->ticket_id);
    }

    public function test_tickets_are_private_to_their_owner()
    {
        $feedback = $this->feedback();
        Passport::actingAs($this->user);
        $id = $this->createTicket([$feedback->id])->json('data.id');

        Passport::actingAs($stranger = User::factory()->create());
        $this->getJson(self::ADMIN.'/tickets')->assertJsonPath('total', 0);
        $this->getJson(self::ADMIN."/tickets/{$id}")->assertNotFound();
        $this->postJson(self::ADMIN."/tickets/{$id}/stage", ['stage' => 'fix'])->assertNotFound();
        $this->postJson(self::ADMIN."/tickets/{$id}/confirm-deploy")->assertNotFound();
        $this->createTicket([$feedback->id])->assertUnprocessable();
        $this->patchJson(self::ADMIN."/feedbacks/{$feedback->id}/status", ['status' => 'dismissed'])->assertNotFound();
    }
}
