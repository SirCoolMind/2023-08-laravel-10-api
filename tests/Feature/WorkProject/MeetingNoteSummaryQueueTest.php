<?php

namespace Tests\Feature\WorkProject;

use App\Models\User;
use HafizRuslan\WorkProject\app\Jobs\SummarizeMeetingNote;
use HafizRuslan\WorkProject\app\Models\MeetingNote;
use HafizRuslan\WorkProject\app\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * AI summaries run on the queue: uploads return at once and the note's summary_status tracks the job.
 */
class MeetingNoteSummaryQueueTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/work-project/v1/admin';

    private const GEMINI = 'generativelanguage.googleapis.com/*';

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(MeetingNote::DISK);
        config(['services.gemini.key' => 'test-key', 'services.gemini.model' => 'gemini-test']);

        $user = User::factory()->create();
        Passport::actingAs($user);
        $this->project = Project::create(['name' => 'HIES', 'user_id' => $user->id]);
    }

    public function test_on_a_real_queue_the_upload_returns_before_the_summary()
    {
        config(['queue.default' => 'database']);
        Http::fake([self::GEMINI => $this->geminiSays("## Summary\nShip it.")]);

        $this->upload()
            ->assertCreated()
            ->assertJsonPath('data.summary_status', 'pending')
            ->assertJsonPath('data.ai_summary', null)
            ->assertJsonPath('message', 'Meeting note uploaded. The AI summary will appear shortly.');

        Http::assertNothingSent();

        $this->work();

        $note = MeetingNote::firstOrFail();
        $this->assertSame('done', $note->summary_status);
        $this->assertSame("## Summary\nShip it.", $note->ai_summary);

        $this->getJson(self::BASE."/projects/{$this->project->id}/notes")
            ->assertJsonPath('data.0.summary_status', 'done');
    }

    public function test_rate_limits_and_server_errors_are_retried_with_a_backoff()
    {
        config(['queue.default' => 'database']);
        Http::fake([self::GEMINI => Http::sequence()
            ->push(['error' => ['message' => 'Resource exhausted']], 429)
            ->push($this->geminiBody('Second time lucky'))]);

        $this->upload()->assertCreated();

        $this->work();
        $this->assertSame('pending', MeetingNote::firstOrFail()->summary_status);
        $this->assertSame(1, DB::table('jobs')->count(), 'released for a retry');

        $this->travel(31)->seconds();
        $this->work();

        $this->assertSame('done', MeetingNote::firstOrFail()->summary_status);
        $this->assertSame('Second time lucky', MeetingNote::firstOrFail()->ai_summary);
        Http::assertSentCount(2);
    }

    public function test_a_rejected_request_is_not_retried()
    {
        config(['queue.default' => 'database']);
        Http::fake([self::GEMINI => Http::response(['error' => ['message' => 'API key not valid']], 400)]);

        $this->upload()->assertCreated();
        $this->work();

        $this->assertSame('failed', MeetingNote::firstOrFail()->summary_status);
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
        Http::assertSentCount(1);
    }

    public function test_on_the_sync_queue_a_failed_summary_still_saves_the_note()
    {
        Http::fake([self::GEMINI => Http::response('Bad gateway', 502)]);

        $this->upload()
            ->assertCreated()
            ->assertJsonPath('data.summary_status', 'failed')
            ->assertJsonPath('message', 'Meeting note uploaded, but the AI summary could not be generated.');

        Http::assertSentCount(1);
    }

    public function test_regenerating_queues_one_job_per_note()
    {
        Http::fake([self::GEMINI => $this->geminiSays('First summary')]);
        $this->upload()->assertCreated()->assertJsonPath('data.summary_status', 'done');
        $note = MeetingNote::firstOrFail();

        config(['queue.default' => 'database']);

        $this->postJson(self::BASE."/projects/{$this->project->id}/notes/{$note->id}/summarize")
            ->assertStatus(202)
            ->assertJsonPath('data.summary_status', 'pending')
            ->assertJsonPath('data.ai_summary', 'First summary');
        $this->postJson(self::BASE."/projects/{$this->project->id}/notes/{$note->id}/summarize")->assertStatus(202);

        $this->assertSame(1, DB::table('jobs')->count(), 'the second click does not queue another call');
    }

    public function test_without_an_ai_key_nothing_is_queued()
    {
        Queue::fake();
        config(['services.gemini.key' => null]);

        $this->upload()->assertCreated()->assertJsonPath('data.summary_status', null);

        Queue::assertNotPushed(SummarizeMeetingNote::class);
    }

    private function upload()
    {
        return $this->post(self::BASE."/projects/{$this->project->id}/notes", [
            'title' => 'Weekly sync',
            'file'  => UploadedFile::fake()->createWithContent('minutes.txt', "Attendees: Ali, Aisyah\nDecision: ship on Friday"),
        ], ['Accept' => 'application/json']);
    }

    private function geminiSays(string $text)
    {
        return Http::response($this->geminiBody($text));
    }

    private function geminiBody(string $text): array
    {
        return ['candidates' => [['content' => ['parts' => [['text' => $text]]]]]];
    }

    private function work(): void
    {
        Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--sleep' => 0]);
    }
}
