<?php

namespace Tests\Feature\WorkProject;

use App\Models\User;
use HafizRuslan\WorkProject\app\Models\MeetingNote;
use HafizRuslan\WorkProject\app\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;
use Tests\TestCase;

class WorkProjectApiTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/work-project/v1/admin';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(MeetingNote::DISK);
        config(['services.gemini.key' => null]);

        $this->user = User::factory()->create();
        Passport::actingAs($this->user);
    }

    public function test_project_crud()
    {
        $id = $this->postJson(self::BASE.'/projects', [
            'name'        => 'HIES Revamp',
            'company'     => 'Unijaya',
            'description' => 'Rewrite the portal',
        ])->assertCreated()->assertJsonPath('data.user_id', $this->user->id)->json('data.id');

        $this->putJson(self::BASE."/projects/{$id}", ['name' => 'HIES 2.0', 'company' => 'Unijaya'])
            ->assertOk()
            ->assertJsonPath('data.name', 'HIES 2.0');

        $this->getJson(self::BASE.'/projects?q=unijaya')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.notes_count', 0);

        $this->deleteJson(self::BASE."/projects/{$id}")->assertOk();
        $this->assertDatabaseMissing('wproject_projects', ['id' => $id]);
    }

    public function test_projects_of_other_users_are_hidden()
    {
        $theirs = Project::create(['name' => 'Secret', 'user_id' => User::factory()->create()->id]);

        $this->getJson(self::BASE.'/projects')->assertJsonPath('total', 0);
        $this->getJson(self::BASE."/projects/{$theirs->id}")->assertNotFound();
        $this->putJson(self::BASE."/projects/{$theirs->id}", ['name' => 'Mine now'])->assertNotFound();
        $this->deleteJson(self::BASE."/projects/{$theirs->id}")->assertNotFound();
        $this->getJson(self::BASE."/projects/{$theirs->id}/notes")->assertNotFound();
        $this->postJson(self::BASE."/projects/{$theirs->id}/members", [
            'name' => 'Me', 'email' => 'me@example.com', 'role' => 'admin',
        ])->assertForbidden();
    }

    public function test_unsafe_sort_columns_are_ignored()
    {
        Project::create(['name' => 'B', 'user_id' => $this->user->id]);
        Project::create(['name' => 'A', 'user_id' => $this->user->id]);

        $this->getJson(self::BASE.'/projects?sort_by=password')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'A');
    }

    public function test_members_can_be_added_updated_and_removed()
    {
        $project = Project::create(['name' => 'HIES', 'user_id' => $this->user->id]);

        $memberId = $this->postJson(self::BASE."/projects/{$project->id}/members", [
            'name' => 'Aisyah', 'email' => 'Aisyah@Example.com', 'role' => 'manager',
        ])->assertCreated()->assertJsonPath('data.user.email', 'aisyah@example.com')->json('data.id');

        $this->postJson(self::BASE."/projects/{$project->id}/members", [
            'name' => 'Aisyah', 'email' => 'aisyah@example.com', 'role' => 'admin',
        ])->assertOk()->assertJsonPath('data.role', 'admin');

        $this->assertSame(1, $project->members()->count());

        $this->deleteJson(self::BASE."/projects/{$project->id}/members/{$memberId}")->assertOk();
        $this->assertSame(0, $project->members()->count());
    }

    public function test_a_member_can_see_the_project_but_not_delete_it()
    {
        $owner = User::factory()->create();
        $project = Project::create(['name' => 'Shared', 'user_id' => $owner->id]);
        $project->members()->create(['user_id' => $this->user->id, 'role' => 'staff']);

        $this->getJson(self::BASE.'/projects')->assertJsonPath('total', 1);
        $this->putJson(self::BASE."/projects/{$project->id}", ['name' => 'Renamed'])->assertForbidden();
        $this->deleteJson(self::BASE."/projects/{$project->id}")->assertForbidden();
    }

    public function test_uploading_a_note_extracts_text_and_summarises_it()
    {
        config(['services.gemini.key' => 'test-key', 'services.gemini.model' => 'gemini-test']);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => "## Summary\nShip it."]]]]],
            ]),
        ]);

        $project = Project::create(['name' => 'HIES', 'user_id' => $this->user->id]);
        $file = UploadedFile::fake()->createWithContent('minutes.txt', "Attendees: Ali, Aisyah\nDecision: ship on Friday");

        $response = $this->post(self::BASE."/projects/{$project->id}/notes", [
            'title' => 'Weekly sync',
            'file'  => $file,
        ], ['Accept' => 'application/json'])->assertCreated();

        $response->assertJsonPath('data.ai_summary', "## Summary\nShip it.")
            ->assertJsonMissingPath('data.file_path');

        Http::assertSent(fn (Request $request) => $request->hasHeader('x-goog-api-key', 'test-key')
            && !str_contains($request->url(), 'key=')
            && str_contains($request->url(), 'gemini-test'));

        $note = MeetingNote::first();
        Storage::disk(MeetingNote::DISK)->assertExists($note->file_path);

        $this->getJson(self::BASE.'/notes/search?q=friday')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.project.name', 'HIES');

        $this->deleteJson(self::BASE."/projects/{$project->id}/notes/{$note->id}")->assertOk();
        Storage::disk(MeetingNote::DISK)->assertMissing($note->file_path);
    }

    public function test_notes_work_without_an_ai_key_and_search_is_private()
    {
        Http::fake();

        $project = Project::create(['name' => 'HIES', 'user_id' => $this->user->id]);

        $this->post(self::BASE."/projects/{$project->id}/notes", [
            'title' => 'Kickoff',
            'file'  => UploadedFile::fake()->createWithContent('kickoff.md', '# Kickoff notes'),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('ai_enabled', false)
            ->assertJsonPath('data.ai_summary', null);

        Http::assertNothingSent();

        Passport::actingAs(User::factory()->create());
        $this->getJson(self::BASE.'/notes/search?q=kickoff')->assertJsonCount(0, 'data');
    }
}
