<?php

declare(strict_types=1);

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_guest_cannot_access_notification_settings(): void
    {
        $this->get(route('settings.notifications'))->assertRedirect('/login');
    }

    public function test_user_can_view_notification_settings(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('settings.notifications'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Settings/Notifications')
                ->has('preferences')
            );
    }

    public function test_user_can_update_notification_settings(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch(route('settings.notifications.update'), [
                'email_enabled' => true,
                'slack_webhook_url' => 'https://hooks.slack.com/services/T00/B00/xxx',
            ])
            ->assertRedirect();

        $user->refresh();
        $this->assertTrue($user->notification_preferences['email_enabled']);
        $this->assertEquals('https://hooks.slack.com/services/T00/B00/xxx', $user->notification_preferences['slack_webhook_url']);
    }

    public function test_user_can_disable_email_notifications(): void
    {
        $user = User::factory()->create([
            'notification_preferences' => ['email_enabled' => true],
        ]);

        $this->actingAs($user)
            ->patch(route('settings.notifications.update'), [
                'email_enabled' => false,
                'slack_webhook_url' => '',
            ])
            ->assertRedirect();

        $user->refresh();
        $this->assertFalse($user->notification_preferences['email_enabled']);
    }

    public function test_validation_rejects_invalid_webhook_url(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch(route('settings.notifications.update'), [
                'email_enabled' => true,
                'slack_webhook_url' => 'not-a-url',
            ])
            ->assertSessionHasErrors('slack_webhook_url');
    }
}
