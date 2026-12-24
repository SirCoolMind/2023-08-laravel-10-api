<?php

namespace Tests\Feature\Feedbacks;

use App\Models\User;
use HafizRuslan\Feedbacks\Models\FeedbackWebsite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class FeedbackProjectsApiTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = '/api/feedbacks/v1/admin';

    private User $user;

    private FeedbackWebsite $system;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->system = FeedbackWebsite::create(['user_id' => $this->user->id, 'name' => 'Shop', 'url' => 'https://shop.example.com']);
        Passport::actingAs($this->user);
    }

    private function sha(string $char): string
    {
        return str_repeat($char, 40);
    }

    private function project(string $type, string $folder, array $extra = []): int
    {
        return $this->postJson(self::ADMIN."/websites/{$this->system->id}/projects", ['name' => ucfirst($type), 'type' => $type, 'folder' => $folder, ...$extra])
            ->assertCreated()->json('data.id');
    }

    /** A ticket in Test locally that changes the given projects. Returns [url, rows keyed by type]. */
    private function ticketFor(array $projectIds): array
    {
        $feedback = $this->system->feedbacks()->create(['message' => 'Total is wrong']);
        $url = self::ADMIN.'/tickets/'.$this->postJson(self::ADMIN.'/tickets', ['feedback_ids' => [$feedback->id], 'title' => 'Wrong total'])->json('data.id');
        $rows = $this->putJson("{$url}/projects", ['project_ids' => $projectIds])->assertOk()->json('data.projects');
        $this->postJson("{$url}/stage", ['stage' => 'fix'])->assertOk();
        $this->postJson("{$url}/stage", ['stage' => 'test'])->assertOk();

        return [$url, array_column($rows, 'id', 'type')];
    }

    private function pass(string $url, int $row, string $char): void
    {
        $this->patchJson("{$url}/projects/{$row}", ['branch' => 'fix/total', 'commit_sha' => $this->sha($char), 'test_status' => 'passed'])->assertOk();
    }

    public function test_a_system_holds_several_projects_in_deploy_order()
    {
        $this->project('mobile', 'shop-app');
        $web = $this->project('frontend', 'shop', ['subfolder' => 'apps/web/']);
        $this->project('backend', 'shop', ['subfolder' => 'apps/api']);

        $this->getJson(self::ADMIN."/websites/{$this->system->id}/projects")->assertOk()
            ->assertJsonPath('data.*.type', ['backend', 'frontend', 'mobile'])
            ->assertJsonPath('data.1.subfolder', 'apps/web');
        $this->getJson(self::ADMIN.'/websites')->assertJsonCount(3, 'data.0.projects');

        $url = self::ADMIN."/websites/{$this->system->id}/projects";
        $this->postJson($url, ['name' => 'Again', 'type' => 'frontend', 'folder' => 'shop', 'subfolder' => 'apps/web'])->assertUnprocessable();
        foreach (['../etc', '/etc', 'a/b', '.ssh', '..', 'sh;op'] as $bad) {
            $this->postJson($url, ['name' => 'Bad', 'type' => 'other', 'folder' => $bad])->assertUnprocessable();
        }
        $this->postJson($url, ['name' => 'Bad', 'type' => 'other', 'folder' => 'shop', 'subfolder' => 'apps/../../x'])->assertUnprocessable();

        $this->ticketFor([$web]);
        $this->deleteJson("{$url}/{$web}")->assertUnprocessable();

        Passport::actingAs(User::factory()->create());
        $this->getJson($url)->assertNotFound();
        $this->deleteJson("{$url}/{$web}")->assertNotFound();
    }

    public function test_a_project_points_to_its_github_repository_and_folder_on_the_owners_computer()
    {
        $url = self::ADMIN."/websites/{$this->system->id}/projects";
        $add = fn (array $data) => $this->postJson($url, ['name' => 'Web', 'type' => 'frontend', ...$data]);

        // Any way of writing the address ends up the same, and the folder name comes from the path.
        $id = $add(['repository' => 'https://user:secret@github.com/Me/Shop.web.git', 'local_path' => '"C:\\Projects\\shop-web\\"'])->assertCreated()
            ->assertJsonPath('data.repository', 'Me/Shop.web')
            ->assertJsonPath('data.local_path', 'C:\\Projects\\shop-web')
            ->assertJsonPath('data.folder', 'shop-web')->json('data.id');

        foreach (['git@github.com:me/shop.git', 'https://github.com/me/shop/tree/main/src', 'me/shop'] as $address) {
            $this->putJson("{$url}/{$id}", ['name' => 'Web', 'type' => 'frontend', 'repository' => $address, 'local_path' => '/home/me/www/shop/'])->assertOk()
                ->assertJsonPath('data.repository', 'me/shop')->assertJsonPath('data.folder', 'shop');
        }

        // A client that doesn't know the new fields leaves them alone; an empty value clears one.
        $this->putJson("{$url}/{$id}", ['name' => 'Web', 'type' => 'frontend', 'folder' => 'shop'])->assertOk()->assertJsonPath('data.local_path', '/home/me/www/shop');
        $this->putJson("{$url}/{$id}", ['name' => 'Web', 'type' => 'frontend', 'folder' => 'shop', 'repository' => ''])->assertOk()->assertJsonPath('data.repository', null);

        foreach (['https://gitlab.com/me/shop', 'shop', 'me/..', "me/shop\nx"] as $bad) {
            $add(['folder' => 'other', 'repository' => $bad])->assertUnprocessable()->assertJsonValidationErrorFor('repository');
        }
        foreach (['www/shop', '/home/me/../root', 'C:\\a\\..\\b', "/home/me/a\nb"] as $bad) {
            $add(['local_path' => $bad])->assertUnprocessable()->assertJsonValidationErrorFor('local_path');
        }
        $add(['local_path' => '/home/me/.ssh'])->assertUnprocessable()->assertJsonValidationErrorFor('folder');

        // The ticket keeps the location it started with.
        [$ticket] = $this->ticketFor([$id]);
        $this->putJson("{$url}/{$id}", ['name' => 'Web', 'type' => 'frontend', 'local_path' => '/home/me/elsewhere'])->assertOk();
        $this->getJson($ticket)->assertJsonPath('data.projects.0.local_path', '/home/me/www/shop');

        $this->putJson(self::ADMIN.'/project-folders', ['folders' => [['folder' => 'shop', 'type' => 'frontend', 'repository' => 'me/shop', 'local_path' => '/home/me/www/shop']]])
            ->assertOk()->assertJsonPath('data.0.repository', 'me/shop')->assertJsonPath('data.0.local_path', '/home/me/www/shop');
    }

    public function test_scanned_folders_are_replaced_and_private()
    {
        $this->putJson(self::ADMIN.'/project-folders', ['folders' => [
            ['folder' => 'shop', 'subfolder' => 'apps/api', 'type' => 'backend', 'stack' => 'Laravel'],
            ['folder' => 'old', 'type' => 'other'],
        ]])->assertOk()->assertJsonCount(2, 'data');
        $this->putJson(self::ADMIN.'/project-folders', ['folders' => [['folder' => 'shop', 'type' => 'backend']]])->assertOk()->assertJsonCount(1, 'data');
        $this->putJson(self::ADMIN.'/project-folders', ['folders' => [['folder' => '/home/me/shop', 'type' => 'backend']]])->assertUnprocessable();

        Passport::actingAs(User::factory()->create());
        $this->getJson(self::ADMIN.'/project-folders')->assertJsonCount(0, 'data');
    }

    public function test_every_project_must_pass_and_the_owner_confirms_exact_commits()
    {
        [$url, $rows] = $this->ticketFor([$this->project('frontend', 'web'), $this->project('backend', 'api')]);

        $this->pass($url, $rows['backend'], 'a');
        $this->postJson("{$url}/stage", ['stage' => 'ready'])->assertUnprocessable();
        $this->pass($url, $rows['frontend'], 'b');
        $this->postJson("{$url}/stage", ['stage' => 'ready'])->assertOk();

        $this->getJson($url)->assertOk()->assertJsonCount(2, 'data.projects')->assertJsonCount(2, 'data.website.projects');

        $this->postJson("{$url}/confirm-deploy")->assertUnprocessable();
        $this->postJson("{$url}/confirm-deploy", ['commits' => [$rows['backend'] => $this->sha('a'), $rows['frontend'] => $this->sha('c')]])->assertUnprocessable();
        $commits = [$rows['backend'] => $this->sha('a'), $rows['frontend'] => $this->sha('b')];
        $this->postJson("{$url}/confirm-deploy", ['commits' => $commits])->assertOk()->assertJsonPath('data.projects.0.confirmed_sha', $this->sha('a'));

        // A later commit drops its test result and the confirmation.
        $this->patchJson("{$url}/projects/{$rows['frontend']}", ['commit_sha' => $this->sha('d')])->assertOk()
            ->assertJsonPath('data.deploy_confirmed_at', null)
            ->assertJsonPath('data.projects.0.confirmed_sha', null)
            ->assertJsonPath('data.projects.1.test_status', null);
        $this->postJson("{$url}/confirm-deploy", ['commits' => $commits])->assertUnprocessable();
    }

    public function test_deploy_runs_in_order_and_mobile_waits_for_its_release()
    {
        [$url, $rows] = $this->ticketFor([$this->project('mobile', 'app'), $this->project('backend', 'api')]);
        $this->pass($url, $rows['backend'], 'a');
        $this->pass($url, $rows['mobile'], 'b');
        $this->postJson("{$url}/stage", ['stage' => 'ready'])->assertOk();
        $deploy = fn ($type, $char) => $this->postJson("{$url}/projects/{$rows[$type]}/deployed", ['commit_sha' => $this->sha($char)]);

        $deploy('backend', 'a')->assertUnprocessable();
        $this->postJson("{$url}/confirm-deploy", ['commits' => [$rows['backend'] => $this->sha('a'), $rows['mobile'] => $this->sha('b')]])->assertOk();

        $deploy('mobile', 'b')->assertUnprocessable();
        $deploy('backend', 'c')->assertUnprocessable();
        $deploy('backend', 'a')->assertOk()->assertJsonPath('data.stage', 'ready');
        $this->postJson("{$url}/stage", ['stage' => 'deployed'])->assertUnprocessable();
        $this->postJson("{$url}/stage", ['stage' => 'closed'])->assertUnprocessable();
        $this->postJson("{$url}/projects/{$rows['mobile']}/released")->assertUnprocessable();
        $deploy('mobile', 'b')->assertOk()->assertJsonPath('data.stage', 'deployed');

        $this->postJson("{$url}/stage", ['stage' => 'closed'])->assertUnprocessable();
        $this->postJson("{$url}/projects/{$rows['mobile']}/released")->assertOk();
        $this->postJson("{$url}/stage", ['stage' => 'closed'])->assertOk();
    }

    public function test_ticket_projects_belong_to_its_system_and_reset_on_a_new_fix()
    {
        $api = $this->project('backend', 'api');
        [$url, $rows] = $this->ticketFor([$api]);
        $this->putJson("{$url}/projects", ['project_ids' => []])->assertUnprocessable();
        $this->pass($url, $rows['backend'], 'a');
        $this->postJson("{$url}/stage", ['stage' => 'fix'])->assertOk()
            ->assertJsonPath('data.projects.0.branch', 'fix/total')
            ->assertJsonPath('data.projects.0.test_status', null)
            ->assertJsonPath('data.projects.0.commit_sha', null);

        $other = FeedbackWebsite::create(['user_id' => $this->user->id, 'name' => 'Other']);
        $foreign = $other->projects()->create(['name' => 'X', 'type' => 'other', 'folder' => 'x', 'deploy_order' => 1]);
        $this->putJson("{$url}/projects", ['project_ids' => [$api, $foreign->id]])->assertUnprocessable();

        Passport::actingAs(User::factory()->create());
        $this->putJson("{$url}/projects", ['project_ids' => [$api]])->assertNotFound();
        $this->postJson("{$url}/projects/{$rows['backend']}/released")->assertNotFound();
    }
}
