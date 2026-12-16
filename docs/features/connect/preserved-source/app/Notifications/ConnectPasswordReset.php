<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class ConnectPasswordReset extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $url = rtrim(config('app.url'), '/').route('connect.password.reset', ['token' => $this->token, 'email' => $notifiable->email], false);

        return (new MailMessage)->subject('Reset your CuePath password')->line('Your account is shared across CuePath Studio and Connect.')
            ->action('Reset password', $url)->line('If you did not request this reset, no action is needed.');
    }
}
