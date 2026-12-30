<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TrainerInvitation extends Notification
{
    public function __construct(public readonly string $token, private readonly string $clubName) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim(config('app.client_url') ?: config('app.url'), '/').'/trainer/invitation?'.http_build_query(['token' => $this->token]);

        return (new MailMessage)
            ->subject('دعوة مدرّب في Gym Manager')
            ->line("دعاك {$this->clubName} للانضمام كمدرّب. استخدم البريد الذي وصلته الدعوة.")
            ->action('فتح الدعوة', $url)
            ->line('تنتهي صلاحية الدعوة بعد 72 ساعة.');
    }
}
