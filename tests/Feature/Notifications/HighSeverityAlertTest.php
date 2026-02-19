<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Models\Analysis;
use App\Models\User;
use App\Notifications\HighSeverityAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class HighSeverityAlertTest extends TestCase
{
    use RefreshDatabase;

    public function test_notification_is_sent_via_mail(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'notification_preferences' => ['email_enabled' => true],
        ]);
        $analysis = Analysis::factory()->create([
            'user_id' => $user->id,
            'severity' => 'warning',
        ]);

        $user->notify(new HighSeverityAlert($analysis));

        Notification::assertSentTo($user, HighSeverityAlert::class, function ($notification, $channels) {
            return in_array('mail', $channels);
        });
    }

    public function test_notification_not_sent_when_all_channels_disabled(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'notification_preferences' => ['email_enabled' => false],
        ]);
        $analysis = Analysis::factory()->create([
            'user_id' => $user->id,
            'severity' => 'critical',
        ]);

        $user->notify(new HighSeverityAlert($analysis));

        Notification::assertNotSentTo($user, HighSeverityAlert::class);
    }

    public function test_notification_includes_slack_when_webhook_set(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'notification_preferences' => [
                'email_enabled' => true,
                'slack_webhook_url' => 'https://hooks.slack.com/services/test',
            ],
        ]);
        $analysis = Analysis::factory()->create([
            'user_id' => $user->id,
            'severity' => 'critical',
        ]);

        $user->notify(new HighSeverityAlert($analysis));

        Notification::assertSentTo($user, HighSeverityAlert::class, function ($notification, $channels) {
            return in_array('mail', $channels) && in_array('slack', $channels);
        });
    }

    public function test_mail_notification_has_correct_content(): void
    {
        $user = User::factory()->create();
        $analysis = Analysis::factory()->create([
            'user_id' => $user->id,
            'severity' => 'critical',
            'type' => 'anomaly_alert',
            'result' => "SEVERITY: CRITICAL\n\nDisk usage is at 98% on server-1.",
        ]);

        $notification = new HighSeverityAlert($analysis);
        $mail = $notification->toMail($user);

        $this->assertStringContainsString('Critical', $mail->subject);
        $this->assertStringContainsString('Anomaly Alert', $mail->subject);
    }
}
