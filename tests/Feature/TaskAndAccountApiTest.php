<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class TaskAndAccountApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_tasks_are_private_to_their_owner()
    {
        $user = User::factory()->create();
        $theirs = Task::create(['name' => 'Their task', 'user_id' => User::factory()->create()->id]);
        Passport::actingAs($user);

        $id = $this->postJson('/api/v1/tasks', ['name' => 'Write tests'])->assertCreated()->json('data.id');

        $this->getJson('/api/v1/tasks')->assertJsonCount(1, 'data');
        $this->patchJson("/api/v1/tasks/{$id}/complete", ['is_completed' => true])
            ->assertOk()
            ->assertJsonPath('data.is_completed', true);

        $this->getJson("/api/v1/tasks/{$theirs->id}")->assertForbidden();
        $this->deleteJson("/api/v1/tasks/{$theirs->id}")->assertForbidden();
        $this->patchJson("/api/v1/tasks/{$theirs->id}/complete", ['is_completed' => true])->assertForbidden();
    }

    public function test_task_name_is_limited_to_255_characters()
    {
        Passport::actingAs(User::factory()->create());

        $this->postJson('/api/v1/tasks', ['name' => str_repeat('a', 256)])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    }

    public function test_updating_the_account_name_keeps_the_email()
    {
        $user = User::factory()->create(['email' => 'hafiz@example.com']);
        Passport::actingAs($user);

        $this->putJson("/api/user-setting/account/{$user->id}", ['name' => 'Hafiz R'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Hafiz R')
            ->assertJsonPath('data.email', 'hafiz@example.com');
    }

    public function test_users_cannot_update_someone_elses_account()
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        Passport::actingAs($user);

        $this->putJson("/api/user-setting/account/{$other->id}", ['name' => 'Hacked'])->assertForbidden();
        $this->assertDatabaseMissing('users', ['name' => 'Hacked']);
    }

    public function test_protected_routes_require_a_token()
    {
        $this->getJson('/api/finance/v1/transaction')->assertUnauthorized();
        $this->getJson('/api/kpop/v1/admin/kpop-item')->assertUnauthorized();
        $this->getJson('/api/work-project/v1/admin/projects')->assertUnauthorized();
    }
}
