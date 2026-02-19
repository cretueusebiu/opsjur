<?php

declare(strict_types=1);

namespace Tests\Feature\Analysis;

use App\Models\Analysis;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ViewAnalysisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_guest_cannot_access_analyses(): void
    {
        $this->get(route('analyses.index'))->assertRedirect('/login');
    }

    public function test_user_can_view_analyses_list(): void
    {
        $user = User::factory()->create();
        Analysis::factory()->count(3)->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->get(route('analyses.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Analyses/Index')
                ->has('analyses.data', 3)
            );
    }

    public function test_user_only_sees_own_analyses(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        Analysis::factory()->count(2)->create(['user_id' => $user->id]);
        Analysis::factory()->count(3)->create(['user_id' => $otherUser->id]);

        $this->actingAs($user)
            ->get(route('analyses.index'))
            ->assertInertia(fn ($page) => $page->has('analyses.data', 2));
    }

    public function test_user_can_filter_by_type(): void
    {
        $user = User::factory()->create();
        Analysis::factory()->create(['user_id' => $user->id, 'type' => 'daily_digest']);
        Analysis::factory()->create(['user_id' => $user->id, 'type' => 'anomaly_alert']);

        $this->actingAs($user)
            ->get(route('analyses.index', ['type' => 'daily_digest']))
            ->assertInertia(fn ($page) => $page->has('analyses.data', 1));
    }

    public function test_user_can_filter_by_severity(): void
    {
        $user = User::factory()->create();
        Analysis::factory()->create(['user_id' => $user->id, 'severity' => 'warning']);
        Analysis::factory()->create(['user_id' => $user->id, 'severity' => 'info']);

        $this->actingAs($user)
            ->get(route('analyses.index', ['severity' => 'warning']))
            ->assertInertia(fn ($page) => $page->has('analyses.data', 1));
    }

    public function test_user_can_view_own_analysis(): void
    {
        $user = User::factory()->create();
        $analysis = Analysis::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->get(route('analyses.show', $analysis))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Analyses/Show')
                ->has('analysis')
            );
    }

    public function test_user_cannot_view_other_users_analysis(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $analysis = Analysis::factory()->create(['user_id' => $otherUser->id]);

        $this->actingAs($user)
            ->get(route('analyses.show', $analysis))
            ->assertForbidden();
    }
}
