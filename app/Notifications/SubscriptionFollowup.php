<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SubscriptionFollowup extends Notification
{
    public function __construct(public string $subject, public string $body, public string $subscriptionUrl, public string $preferencesUrl) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->mailer(config('campaigns.mailer') ?: config('mail.default'))->subject($this->subject);
        foreach (preg_split('/\r?\n\s*\r?\n/', $this->body) as $paragraph) {
            $message->line($paragraph);
        }

        return $message->action('Continue in CuePath', $this->subscriptionUrl)->line('Email preferences: '.$this->preferencesUrl);
    }
}
