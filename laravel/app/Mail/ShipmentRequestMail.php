<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * A shipping request was made or approved. Takes plain values rather than the model: a pending reschedule can be
 * revised before the queue gets to this, and each email should describe the request as it was when sent.
 */
class ShipmentRequestMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** @param array<string, string> $details label => value, in display order */
    public function __construct(
        public string $heading,
        public string $summary,
        public array $details,
        public ?string $notes,
        public string $url,
        public string $buttonLabel,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->heading}: {$this->summary}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.shipments.request');
    }
}
