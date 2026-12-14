<?php

namespace HiEvents\Mail\Admin;

use HiEvents\DomainObjects\AccountDomainObject;
use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\Mail\BaseMail;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * @uses /backend/resources/views/emails/admin/organizer-profile-flagged-as-spam.blade.php
 */
class OrganizerProfileFlaggedAsSpamMail extends BaseMail
{
    public function __construct(
        private readonly OrganizerDomainObject $organizer,
        private readonly AccountDomainObject $account,
        private readonly array $verdict,
    ) {
        parent::__construct();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('[Action Required] Organizer Profile Flagged as Spam - :name', [
                'name' => $this->organizer->getName(),
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.admin.organizer-profile-flagged-as-spam',
            with: [
                'organizer' => $this->organizer,
                'account' => $this->account,
                'verdict' => $this->verdict,
                'reviewUrl' => config('app.frontend_url').'/admin/spam-events',
            ]
        );
    }
}
