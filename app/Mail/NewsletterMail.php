<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * One newsletter email (a new article or a custom mailing) to one subscriber.
 * Built by NewsletterEmailService; $data is the view model for
 * emails.newsletter / emails.newsletter-text.
 */
class NewsletterMail extends Mailable
{
    use Queueable, SerializesModels;

    public $data;

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public function build()
    {
        $unsubscribeUrl = $this->data['unsubscribe_url'];

        return $this->subject($this->data['subject'])
            ->view('emails.newsletter', ['d' => $this->data])
            ->text('emails.newsletter-text', ['d' => $this->data])
            ->withSwiftMessage(function ($message) use ($unsubscribeUrl) {
                $headers = $message->getHeaders();
                // RFC 8058 one-click unsubscribe (Gmail/Yahoo bulk-sender rules).
                $headers->addTextHeader('List-Unsubscribe', '<' . $unsubscribeUrl . '>');
                $headers->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
                $headers->addTextHeader('Precedence', 'bulk');
                $headers->addTextHeader('X-Auto-Response-Suppress', 'OOF, AutoReply');
            });
    }
}
