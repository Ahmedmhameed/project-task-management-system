<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class ProjectApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        Passport::actingAs($this->user, ['*']);
    }

    public function test_authenticated_user_can_list_own_projects(): void
    {
        $project = $this->user->projects()->create([
            'name' => 'My Project',
            'description' => 'My project description.',
        ]);

        $otherUser = User::factory()->create();

        $otherUser->projects()->create([
            'name' => 'Other User Project',
            'description' => 'Private project.',
        ]);

        $response = $this->getJson('/api/projects');

        $response->assertOk()
            ->assertJsonFragment([
                'name' => 'My Project',
            ])
            ->assertJsonMissing([
                'name' => 'Other User Project',
            ]);
    }

    public function test_authenticated_user_can_create_a_project(): void
    {
        $response = $this->postJson('/api/projects', [
            'name' => 'New API Project',
            'description' => 'Created through API.',
        ]);

        $response->assertCreated()
            ->assertJsonPath('project.name', 'New API Project');

        $this->assertDatabaseHas('projects', [
            'name' => 'New API Project',
            'user_id' => $this->user->id,
        ]);
    }

    public function test_project_creation_requires_a_name(): void
    {
        $response = $this->postJson('/api/projects', [
            'description' => 'Project without a name.',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_user_can_view_own_project(): void
    {
        $project = $this->user->projects()->create([
            'name' => 'My Project',
            'description' => 'Description.',
        ]);

        $this->getJson("/api/projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('project.id', $project->id);
    }

    public function test_user_cannot_view_another_users_project(): void
    {
        $otherUser = User::factory()->create();

        $project = $otherUser->projects()->create([
            'name' => 'Private Project',
            'description' => 'Not accessible.',
        ]);

        $this->getJson("/api/projects/{$project->id}")
            ->assertNotFound();
    }

    public function test_user_can_update_own_project(): void
    {
        $project = $this->user->projects()->create([
            'name' => 'Old Project Name',
            'description' => 'Old description.',
        ]);

        $this->putJson("/api/projects/{$project->id}", [
            'name' => 'Updated Project Name',
            'description' => 'Updated description.',
        ])->assertOk();

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'name' => 'Updated Project Name',
        ]);
    }

    public function test_user_cannot_update_another_users_project(): void
    {
        $otherUser = User::factory()->create();

        $project = $otherUser->projects()->create([
            'name' => 'Private Project',
            'description' => 'Private.',
        ]);

        $this->putJson("/api/projects/{$project->id}", [
            'name' => 'Modified Project',
            'description' => 'Modified.',
        ])->assertNotFound();
    }

    public function test_user_can_delete_own_project(): void
    {
        $project = $this->user->projects()->create([
            'name' => 'Project to Delete',
            'description' => 'Delete this project.',
        ]);

        $this->deleteJson("/api/projects/{$project->id}")
            ->assertOk();

        $this->assertDatabaseMissing('projects', [
            'id' => $project->id,
        ]);
    }

    public function test_user_cannot_delete_another_users_project(): void
    {
        $otherUser = User::factory()->create();

        $project = $otherUser->projects()->create([
            'name' => 'Private Project',
            'description' => 'Do not delete.',
        ]);

        $this->deleteJson("/api/projects/{$project->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
        ]);
    }
    public function test_api_cannot_delete_project_with_tasks(): void
    {
        $project = $this->user->projects()->create([
            'name' => 'Project With Tasks',
            'description' => 'This project has a task.',
        ]);

        $project->tasks()->create([
            'title' => 'Blocking task',
            'description' => 'Keeps the project in place.',
            'status' => 'Pending',
            'due_date' => now()->addDay()->toDateString(),
        ]);

        $response = $this->deleteJson('/api/projects/' . $project->id);

        $response->assertStatus(409);
        $this->assertDatabaseHas('projects', ['id' => $project->id]);
    }

    public function test_api_project_list_is_paginated(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            $this->user->projects()->create([
                'name' => "Paged Project {$i}",
                'description' => "Description {$i}.",
            ]);
        }

        $this->getJson('/api/projects')
            ->assertOk()
            ->assertJsonCount(15, 'projects')
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.total', 20);

        $this->getJson('/api/projects?page=2')
            ->assertOk()
            ->assertJsonCount(5, 'projects');
    }
}
