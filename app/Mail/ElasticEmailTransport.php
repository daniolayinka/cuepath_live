<?php

namespace App\Mail;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

class ElasticEmailTransport extends AbstractTransport
{
    protected function doSend(SentMessage $message): void
    {
        $key = config('services.elastic_email.api_key');
        if (! is_string($key) || $key === '') {
            throw new TransportException('Elastic Email API key is not configured.');
        }
        $email = $message->getOriginalMessage();
        if (! $email instanceof Email) {
            throw new TransportException('Elastic Email API requires a structured email message.');
        }
        $body = [];
        foreach (['HTML' => $email->getHtmlBody(), 'PlainText' => $email->getTextBody()] as $type => $value) {
            if ($value !== null) {
                $body[] = ['ContentType' => $type, 'Content' => $value, 'Charset' => 'UTF-8'];
            }
        }
        $headers = [];
        foreach (['List-Unsubscribe', 'List-Unsubscribe-Post', 'X-Entity-Ref-ID'] as $name) {
            if ($header = $email->getHeaders()->get($name)) {
                $headers[$name] = $header->getBodyAsString();
            }
        }
        $postback = $email->getHeaders()->get('X-ElasticEmail-Postback')?->getBodyAsString();
        $tracking = $postback && $email->getHeaders()->get('X-CuePath-Tracking-Source')?->getBodyAsString() === 'elastic_email';
        $content = ['From' => $email->getFrom()[0]->toString(), 'Subject' => $email->getSubject(), 'Body' => $body];
        if ($headers) {
            $content['Headers'] = $headers;
        }
        if ($postback) {
            $content['Postback'] = $postback;
        }
        if ($email->getReplyTo()) {
            $content['ReplyTo'] = $email->getReplyTo()[0]->toString();
        }
        foreach ($email->getAttachments() as $attachment) {
            if ($attachment->getDisposition() === 'inline') {
                throw new TransportException('Use hosted editorial images for Elastic Email campaigns.');
            }
            $content['Attachments'][] = ['BinaryContent' => base64_encode($attachment->getBody()), 'Name' => $attachment->getFilename() ?: 'attachment', 'ContentType' => $attachment->getMediaType().'/'.$attachment->getMediaSubtype()];
        }
        $addresses = fn (array $values): array => array_map(fn (Address $address): string => $address->getAddress(), $values);
        $payload = ['Recipients' => ['To' => $addresses($email->getTo()), 'CC' => $addresses($email->getCc()), 'BCC' => $addresses($email->getBcc())], 'Content' => $content,
            'Options' => ['TrackOpens' => (bool) $tracking && config('services.elastic_email.track_opens', true), 'TrackClicks' => (bool) $tracking && config('services.elastic_email.track_clicks', true)]];
        try {
            $response = Http::acceptJson()->withHeaders(['X-ElasticEmail-ApiKey' => $key, 'Idempotency-Key' => $postback ? hash('sha256', 'cuepath:'.$postback) : (string) Str::uuid()])
                ->connectTimeout(10)->timeout((int) config('mail.mailers.elastic_email.timeout', 20))->post('https://api.elasticemail.com/v4/emails/transactional', $payload);
        } catch (ConnectionException) {
            throw new TransportException('Elastic Email API connection failed; sending outcome requires review.');
        }
        if (! $response->successful()) {
            throw new TransportException('Elastic Email API rejected the request (HTTP '.$response->status().').');
        }
        $id = $response->json('MessageID');
        if (! is_string($id) || $id === '' || strlen($id) > 255) {
            throw new TransportException('Elastic Email API did not return a usable message ID; sending outcome requires review.');
        }
        $message->setMessageId($id);
    }

    public function __toString(): string
    {
        return 'elastic-email-api';
    }
}
