<?php

namespace App\Mail;

use App\Services\EmailBroadcasts\RenderedEmail;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * One rendered broadcast email. Sent synchronously from the chunk job (never
 * queued itself) so the job can record the outcome of each send.
 */
class EmailBroadcastMail extends Mailable
{
    /**
     * @param  array<string, string>  $messageMetadata  Postmark metadata (string values)
     * @param  string|null  $messageTag  Postmark allows a single tag per message
     */
    public function __construct(
        public readonly RenderedEmail $rendered,
        public readonly string $fromName,
        public readonly string $fromAddress,
        public readonly ?string $replyToAddress = null,
        public readonly ?string $unsubscribeUrl = null,
        public readonly array $messageMetadata = [],
        public readonly ?string $messageTag = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address($this->fromAddress, $this->fromName),
            replyTo: $this->replyToAddress ? [new Address($this->replyToAddress)] : [],
            subject: $this->rendered->subject,
            tags: $this->messageTag ? [$this->messageTag] : [],
            metadata: $this->messageMetadata,
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'emails.broadcasts.text',
            with: ['text' => $this->rendered->text],
            htmlString: $this->rendered->html,
        );
    }

    public function headers(): Headers
    {
        if (! $this->unsubscribeUrl) {
            return new Headers;
        }

        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->unsubscribeUrl.'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }
}
