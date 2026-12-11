<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

class CampaignMessage extends Mailable
{
    /** @param array<string, mixed> $messageData */
    public function __construct(public array $messageData) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->messageData['subjectLine']);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.campaign', with: $this->messageData);
    }

    public function headers(): Headers
    {
        $headers = empty($this->messageData['unsubscribeUrl']) ? [] : [
            'List-Unsubscribe' => '<'.$this->messageData['unsubscribeUrl'].'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ];
        if (! empty($this->messageData['providerPostback'])) {
            $headers['X-ElasticEmail-Postback'] = $this->messageData['providerPostback'];
            $headers['X-CuePath-Tracking-Source'] = $this->messageData['trackingSource'] ?? 'cuepath';
        }

        return new Headers(text: $headers);
    }
}
