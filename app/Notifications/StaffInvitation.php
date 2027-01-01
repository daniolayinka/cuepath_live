<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StaffInvitation extends Notification
{
    public function __construct(public readonly string $url, public readonly string $role) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your CuePath staff invitation')
            ->line('You have been invited to join the CuePath staff as '.str_replace('_', ' ', $this->role).'.')
            ->action('Review invitation', $this->url)
            ->line('Sign in with this email address, verify it, then open this invitation to accept. The link expires in 48 hours.');
    }
}
