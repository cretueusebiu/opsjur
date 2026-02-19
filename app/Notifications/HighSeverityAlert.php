<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Analysis;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Messages\SlackMessage;
use Illuminate\Notifications\Notification;

class HighSeverityAlert extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Analysis $analysis,
    ) {
        $this->onQueue('notifications');
    }

    /**
     * @return array<string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['mail'];

        $prefs = $notifiable->notification_preferences ?? [];

        if (! empty($prefs['slack_webhook_url'])) {
            $channels[] = 'slack';
        }

        if (isset($prefs['email_enabled']) && $prefs['email_enabled'] === false) {
            $channels = array_filter($channels, fn ($c) => $c !== 'mail');
        }

        return array_values($channels);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $typeLabel = $this->analysis->type->value === 'daily_digest' ? 'Daily Digest' : 'Anomaly Alert';
        $severityLabel = ucfirst($this->analysis->severity->value);

        return (new MailMessage)
            ->subject("[OpsJur] {$severityLabel}: {$typeLabel}")
            ->greeting("Server Alert: {$severityLabel}")
            ->line("A {$typeLabel} has been flagged with **{$severityLabel}** severity.")
            ->line($this->getPreview())
            ->action('View Analysis', url("/analyses/{$this->analysis->id}"))
            ->line('Review this analysis promptly to ensure your infrastructure is healthy.');
    }

    public function toSlack(object $notifiable): SlackMessage
    {
        $typeLabel = $this->analysis->type->value === 'daily_digest' ? 'Daily Digest' : 'Anomaly Alert';
        $severityLabel = ucfirst($this->analysis->severity->value);
        $emoji = $this->analysis->severity->value === 'critical' ? ':rotating_light:' : ':warning:';

        return (new SlackMessage)
            ->to($notifiable->notification_preferences['slack_webhook_url'] ?? '')
            ->content("{$emoji} *OpsJur {$severityLabel}: {$typeLabel}*\n{$this->getPreview()}");
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'analysis_id' => $this->analysis->id,
            'type' => $this->analysis->type->value,
            'severity' => $this->analysis->severity->value,
        ];
    }

    private function getPreview(): string
    {
        $text = $this->analysis->result;
        $lines = explode("\n", $text);
        $lines = array_filter($lines, fn ($l) => ! str_starts_with(trim($l), 'SEVERITY:'));

        return mb_substr(implode(' ', $lines), 0, 300);
    }
}
