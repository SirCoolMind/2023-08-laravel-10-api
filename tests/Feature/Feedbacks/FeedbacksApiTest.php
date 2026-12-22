<?php

namespace Tests\Feature\Feedbacks;

use App\Models\User;
use HafizRuslan\Feedbacks\Models\Feedback;
use HafizRuslan\Feedbacks\Models\FeedbackWebsite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class FeedbacksApiTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = '/api/feedbacks/v1/admin';

    private const PUBLIC = '/api/feedbacks/v1/public';

    private const CHROME_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    private function website(array $attributes = []): FeedbackWebsite
    {
        return FeedbackWebsite::create([
            'user_id' => $this->user->id,
            'name'    => 'Kedai Kopi',
            'url'     => 'https://kopi.example.com',
            ...$attributes,
        ]);
    }

    public function test_owner_manages_websites_and_gets_embed_snippets()
    {
        Passport::actingAs($this->user);

        $response = $this->postJson(self::ADMIN.'/websites', [
            'name'            => 'Kedai Kopi',
            'url'             => 'https://kopi.example.com',
            'allowed_origins' => ['https://kopi.example.com', ' '],
            'settings'        => ['color' => '#FF5500', 'title' => 'Tell us', 'unknown' => 'dropped'],
        ])->assertCreated();

        $data = $response->json('data');
        $this->assertStringStartsWith('fbk_', $data['public_key']);
        $this->assertSame(['https://kopi.example.com'], $data['allowed_origins']);
        $this->assertSame('#FF5500', $data['settings']['color']);
        $this->assertSame('Feedback', $data['settings']['button_label']);
        $this->assertArrayNotHasKey('unknown', $data['settings']);
        $this->assertSame(['bubble', 'inline', 'modal', 'trigger', 'hosted', 'iframe', 'html-form', 'api', 'gtm'], array_column($data['embed_methods'], 'key'));
        $this->assertStringContainsString($data['public_key'], $data['embed_methods'][0]['snippets'][0]['code']);
        $this->assertStringContainsString('data-color="#FF5500"', $data['embed_methods'][0]['snippets'][0]['code']);

        $id = $data['id'];
        $oldKey = $data['public_key'];

        $this->getJson(self::ADMIN.'/websites')->assertOk()->assertJsonPath('data.0.feedbacks_count', 0);
        $this->putJson(self::ADMIN."/websites/{$id}", ['name' => 'Kopi 2', 'is_active' => false])
            ->assertOk()->assertJsonPath('data.name', 'Kopi 2')->assertJsonPath('data.is_active', false);

        $newKey = $this->postJson(self::ADMIN."/websites/{$id}/regenerate-key")->assertOk()->json('data.public_key');
        $this->assertNotSame($oldKey, $newKey);

        $this->deleteJson(self::ADMIN."/websites/{$id}")->assertOk();
        $this->assertDatabaseMissing('feedback_websites', ['id' => $id]);
    }

    public function test_visitor_submits_feedback_with_identifier()
    {
        $website = $this->website();

        $this->withHeaders([
            'User-Agent'      => self::CHROME_UA,
            'Accept-Language' => 'en-MY,en;q=0.9',
            'Origin'          => 'https://kopi.example.com',
        ])->postJson(self::PUBLIC."/{$website->public_key}", [
            'name'    => 'Aisyah',
            'email'   => 'aisyah@example.com',
            'message' => 'The latte was great',
            'context' => [
                'page_url'   => 'https://kopi.example.com/menu',
                'timezone'   => 'Asia/Kuala_Lumpur',
                'screen'     => '1920x1080',
                'touch'      => false,
                'languages'  => ['en-MY', 'ms'],
                'ip'         => '6.6.6.6',
                'evil_extra' => 'dropped',
            ],
        ])->assertCreated()->assertJsonPath('message', 'Thank you! Your feedback has been sent.');

        $feedback = Feedback::sole();
        $id = $feedback->user_identifier;

        $this->assertSame('The latte was great', $feedback->message);
        $this->assertSame('127.0.0.1', $id['ip']);
        $this->assertSame('Chrome', $id['browser']);
        $this->assertSame('Windows', $id['os']);
        $this->assertSame('desktop', $id['device']);
        $this->assertSame('Asia/Kuala_Lumpur', $id['timezone']);
        $this->assertSame('https://kopi.example.com/menu', $id['page_url']);
        $this->assertSame(['en-MY', 'ms'], $id['languages']);
        $this->assertFalse($id['touch']);
        $this->assertArrayNotHasKey('evil_extra', $id);
    }

    public function test_cors_preflight_and_origin_rules()
    {
        $open = $this->website();
        $locked = $this->website(['allowed_origins' => ['kopi.example.com']]);

        $this->call('OPTIONS', self::PUBLIC."/{$open->public_key}", [], [], [], [
            'HTTP_ORIGIN'                        => 'https://anything.test',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ])->assertNoContent()->assertHeader('Access-Control-Allow-Origin', 'https://anything.test');

        $this->call('OPTIONS', self::PUBLIC."/{$locked->public_key}", [], [], [], [
            'HTTP_ORIGIN'                        => 'https://evil.test',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ])->assertHeaderMissing('Access-Control-Allow-Origin');

        $this->withHeader('Origin', 'https://evil.test')
            ->postJson(self::PUBLIC."/{$locked->public_key}", ['message' => 'spam'])
            ->assertForbidden();

        $this->withHeader('Origin', 'https://kopi.example.com')
            ->postJson(self::PUBLIC."/{$locked->public_key}", ['message' => 'hello'])
            ->assertCreated()
            ->assertHeader('Access-Control-Allow-Origin', 'https://kopi.example.com');
    }

    public function test_honeypot_inactive_and_validation()
    {
        $website = $this->website(['settings' => ['require_email' => true]]);

        $this->postJson(self::PUBLIC."/{$website->public_key}", ['message' => 'bot', 'email' => 'b@b.co', '_hp' => 'http://spam'])
            ->assertCreated();
        $this->assertSame(0, Feedback::count());

        $this->postJson(self::PUBLIC."/{$website->public_key}", ['message' => 'no email'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->postJson(self::PUBLIC.'/fbk_doesnotexist', ['message' => 'x'])->assertNotFound();

        $website->update(['is_active' => false]);
        $this->postJson(self::PUBLIC."/{$website->public_key}", ['message' => 'x', 'email' => 'a@b.co'])->assertNotFound();
        $this->getJson(self::PUBLIC."/{$website->public_key}/config")->assertNotFound();
    }

    public function test_plain_html_form_redirects_back_to_the_site_only()
    {
        $website = $this->website();

        $this->withHeaders(['Origin' => 'https://kopi.example.com', 'Referer' => 'https://kopi.example.com/contact'])
            ->post(self::PUBLIC."/{$website->public_key}", [
                'message'   => 'Form post',
                '_redirect' => 'https://kopi.example.com/contact?x=1#top',
            ])->assertRedirect('https://kopi.example.com/contact?x=1&feedback=sent');

        $this->assertSame('html_form', Feedback::sole()->user_identifier['submitted_via']);

        $this->withHeaders(['Origin' => 'https://kopi.example.com'])
            ->post(self::PUBLIC."/{$website->public_key}", [
                'message'   => 'Open redirect attempt',
                '_redirect' => 'https://evil.test/phish',
            ])->assertCreated();
    }

    public function test_submissions_are_rate_limited()
    {
        $website = $this->website();

        for ($i = 0; $i < 10; $i++) {
            $this->postJson(self::PUBLIC."/{$website->public_key}", ['message' => "m{$i}"])->assertCreated();
        }

        $this->postJson(self::PUBLIC."/{$website->public_key}", ['message' => 'one too many'])->assertTooManyRequests();
    }

    public function test_config_and_hosted_page()
    {
        $website = $this->website(['settings' => ['title' => 'Talk to us']]);

        $this->getJson(self::PUBLIC."/{$website->public_key}/config")
            ->assertOk()->assertJsonPath('data.title', 'Talk to us')->assertJsonPath('data.name', 'Kedai Kopi');

        $this->get("/feedback/{$website->public_key}")
            ->assertOk()->assertSee('data-trackify-feedback="'.$website->public_key.'"', false)->assertSee('Kedai Kopi');

        $this->get('/feedback/fbk_nope')->assertNotFound();
    }

    public function test_owner_reads_lists_and_deletes_feedback_and_others_cannot()
    {
        $website = $this->website();
        $first = $website->feedbacks()->create(['message' => 'Great coffee']);
        $website->feedbacks()->create(['message' => 'Slow wifi', 'email' => 'x@y.z']);

        Passport::actingAs($this->user);

        $this->getJson(self::ADMIN."/websites/{$website->id}/feedbacks")->assertOk()->assertJsonPath('total', 2);
        $this->getJson(self::ADMIN."/websites/{$website->id}/feedbacks?q=wifi")->assertOk()->assertJsonPath('total', 1);

        $this->patchJson(self::ADMIN."/feedbacks/{$first->id}/read")->assertOk();
        $this->getJson(self::ADMIN."/websites/{$website->id}/feedbacks?status=unread")->assertOk()->assertJsonPath('total', 1);
        $this->getJson(self::ADMIN.'/websites')->assertJsonPath('data.0.unread_count', 1)->assertJsonPath('data.0.feedbacks_count', 2);

        Passport::actingAs(User::factory()->create());
        $this->getJson(self::ADMIN."/websites/{$website->id}")->assertNotFound();
        $this->getJson(self::ADMIN."/websites/{$website->id}/feedbacks")->assertNotFound();
        $this->deleteJson(self::ADMIN."/feedbacks/{$first->id}")->assertNotFound();

        Passport::actingAs($this->user);
        $this->deleteJson(self::ADMIN."/feedbacks/{$first->id}")->assertOk();
        $this->assertSame(1, Feedback::count());
    }

    public function test_owner_lists_all_feedback_and_resolves_it_with_a_note()
    {
        $kopi = $this->website();
        $teh = $this->website(['name' => 'Kedai Teh', 'url' => 'https://teh.example.com']);
        $bug = $kopi->feedbacks()->create(['message' => 'Menu button broken']);
        $teh->feedbacks()->create(['message' => 'Love it']);
        $other = FeedbackWebsite::create(['user_id' => User::factory()->create()->id, 'name' => 'Not mine']);
        $notMine = $other->feedbacks()->create(['message' => 'Hidden']);

        Passport::actingAs($this->user);

        $this->getJson(self::ADMIN.'/feedbacks')->assertOk()->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.website.name', 'Kedai Teh');
        $this->getJson(self::ADMIN."/feedbacks?website_id={$kopi->id}")->assertJsonPath('total', 1);
        $this->getJson(self::ADMIN."/feedbacks/{$bug->id}")->assertOk()
            ->assertJsonPath('data.message', 'Menu button broken')
            ->assertJsonPath('data.website.url', 'https://kopi.example.com');
        $this->getJson(self::ADMIN."/feedbacks/{$notMine->id}")->assertNotFound();
        $this->patchJson(self::ADMIN."/feedbacks/{$notMine->id}/resolve")->assertNotFound();

        $this->patchJson(self::ADMIN."/feedbacks/{$bug->id}/resolve", ['note' => str_repeat('x', 5001)])->assertUnprocessable();
        $this->patchJson(self::ADMIN."/feedbacks/{$bug->id}/resolve", ['note' => 'Fixed the menu toggle'])
            ->assertOk()->assertJsonPath('data.resolution_note', 'Fixed the menu toggle');

        $bug->refresh();
        $this->assertNotNull($bug->resolved_at);
        $this->assertNotNull($bug->read_at);

        $this->getJson(self::ADMIN.'/feedbacks?status=open')->assertJsonPath('total', 1);
        $this->getJson(self::ADMIN.'/feedbacks?status=resolved')->assertJsonPath('total', 1);
        $this->getJson(self::ADMIN."/websites/{$kopi->id}/feedbacks?status=open")->assertJsonPath('total', 0);
        $this->getJson(self::ADMIN.'/websites?sort_by=name')->assertJsonPath('data.0.open_count', 0)
            ->assertJsonPath('data.1.open_count', 1);

        $this->patchJson(self::ADMIN."/feedbacks/{$bug->id}/unresolve")->assertOk();
        $this->assertNull($bug->refresh()->resolved_at);
        $this->assertNull($bug->resolution_note);
    }

    public function test_fixer_token_command_writes_and_rotates_the_token()
    {
        $this->artisan('passport:client', ['--personal' => true, '--name' => 'PAT', '--provider' => 'users']);
        $path = sys_get_temp_dir().'/trackify-fixer-'.uniqid().'/token';

        $this->artisan('feedbacks:fixer-token', ['user' => $this->user->id, '--path' => $path])->assertSuccessful();
        $first = trim(file_get_contents($path));
        $this->assertSame('0600', substr(sprintf('%o', fileperms($path)), -4));

        $this->artisan('feedbacks:fixer-token', ['user' => $this->user->id, '--path' => $path])->assertSuccessful();
        $this->assertNotSame($first, trim(file_get_contents($path)));
        $this->assertSame(1, $this->user->tokens()->where('name', 'claude-feedback-fixer')->where('revoked', false)->count());

        $this->artisan('feedbacks:fixer-token', ['user' => $this->user->id, '--revoke' => true])->assertSuccessful();
        $this->assertSame(0, $this->user->tokens()->where('revoked', false)->count());
        $this->artisan('feedbacks:fixer-token', ['user' => 999999])->assertFailed();

        unlink($path);
        rmdir(dirname($path));
    }

    public function test_widget_file_can_be_loaded_by_cross_origin_isolated_sites(): void
    {
        $this->get('/api/feedbacks/v1/trackify-feedback.js')
            ->assertOk()
            ->assertHeader('Cross-Origin-Resource-Policy', 'cross-origin')
            ->assertHeader('Content-Type', 'application/javascript; charset=utf-8');
    }
}
