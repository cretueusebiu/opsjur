<?php

declare(strict_types=1);

namespace Tests\Feature\Server;

use App\Enums\ServerStatus;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServerCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_guest_cannot_access_servers(): void
    {
        $this->get(route('servers.index'))->assertRedirect(route('login'));
        $this->get(route('servers.create'))->assertRedirect(route('login'));
    }

    public function test_user_can_view_server_list(): void
    {
        $user = User::factory()->create();
        Server::factory()->count(3)->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->get(route('servers.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Servers/Index')
                ->has('servers', 3)
            );
    }

    public function test_user_only_sees_own_servers(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        Server::factory()->count(2)->create(['user_id' => $user->id]);
        Server::factory()->count(3)->create(['user_id' => $otherUser->id]);

        $this->actingAs($user)
            ->get(route('servers.index'))
            ->assertInertia(fn ($page) => $page->has('servers', 2));
    }

    public function test_user_can_view_create_form(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('servers.create'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Servers/Create')
                ->has('types')
            );
    }

    public function test_user_can_add_server(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('servers.store'), [
                'name' => 'my-api',
                'hostname' => 'api.example.com',
                'ip_address' => '10.0.0.1',
                'type' => 'web',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('servers', [
            'user_id' => $user->id,
            'name' => 'my-api',
            'hostname' => 'api.example.com',
            'type' => 'web',
            'status' => 'offline',
        ]);
    }

    public function test_api_key_is_generated_on_creation(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->post(route('servers.store'), [
                'name' => 'test-server',
                'type' => 'web',
            ]);

        $response->assertSessionHas('api_key');

        $server = Server::where('user_id', $user->id)->first();
        $this->assertNotNull($server->api_key);
        $this->assertEquals(64, strlen($server->api_key)); // SHA-256 hex
    }

    public function test_user_cannot_add_server_with_invalid_data(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('servers.store'), [
                'name' => '',
                'type' => 'invalid',
            ])
            ->assertSessionHasErrors(['name', 'type']);
    }

    public function test_user_can_view_own_server(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->get(route('servers.show', $server))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Servers/Show')
                ->has('server')
            );
    }

    public function test_user_cannot_view_other_users_server(): void
    {
        $user = User::factory()->create();
        $otherServer = Server::factory()->create();

        $this->actingAs($user)
            ->get(route('servers.show', $otherServer))
            ->assertForbidden();
    }

    public function test_user_can_delete_own_server(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->delete(route('servers.destroy', $server))
            ->assertRedirect(route('servers.index'));

        $this->assertSoftDeleted('servers', ['id' => $server->id]);
    }

    public function test_user_cannot_delete_other_users_server(): void
    {
        $user = User::factory()->create();
        $otherServer = Server::factory()->create();

        $this->actingAs($user)
            ->delete(route('servers.destroy', $otherServer))
            ->assertForbidden();
    }

    public function test_user_can_revoke_api_key(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $oldKey = $server->api_key;

        $this->actingAs($user)
            ->post(route('servers.revoke-key', $server))
            ->assertRedirect()
            ->assertSessionHas('api_key');

        $server->refresh();
        $this->assertNotEquals($oldKey, $server->api_key);
        $this->assertEquals(ServerStatus::Offline, $server->status);
    }

    public function test_user_cannot_revoke_other_users_server_key(): void
    {
        $user = User::factory()->create();
        $otherServer = Server::factory()->create();

        $this->actingAs($user)
            ->post(route('servers.revoke-key', $otherServer))
            ->assertForbidden();
    }
}
