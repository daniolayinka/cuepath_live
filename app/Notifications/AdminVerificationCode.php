<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AdminVerificationCode extends Notification
{
    public function __construct(public string $code) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your CuePath staff verification code')
            ->line('Use this code to open your CuePath admin session:')
            ->line($this->code)
            ->line('This code expires in 10 minutes. If you did not request it, do not share it.');
    }
}
