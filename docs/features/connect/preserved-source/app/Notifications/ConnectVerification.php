<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\URL;

class ConnectVerification extends VerifyEmail
{
    public function toMail($notifiable): MailMessage
    {
        $url = rtrim(config('app.url'), '/').URL::temporarySignedRoute('connect.verification.verify', now()->addMinutes(60),
            ['id' => $notifiable->getKey(), 'hash' => sha1($notifiable->getEmailForVerification())], absolute: false);

        return (new MailMessage)->subject('Verify your CuePath Connect email')->greeting('Welcome to CuePath Connect')
            ->line('Verify your email to join your Communities and Meetings.')->action('Verify email', $url)
            ->line('You do not need to create a studio workspace to participate.');
    }
}
