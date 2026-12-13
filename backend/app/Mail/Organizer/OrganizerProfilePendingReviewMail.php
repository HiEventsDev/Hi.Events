<?php

namespace HiEvents\Mail\Organizer;

use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\Mail\BaseMail;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * @uses /backend/resources/views/emails/organizer/organizer-profile-pending-review.blade.php
 */
class OrganizerProfilePendingReviewMail extends BaseMail
{
    public function __construct(
        private readonly OrganizerDomainObject $organizer,
    ) {
        parent::__construct();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('Your organizer page ":name" is pending review', [
                'name' => $this->organizer->getName(),
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.organizer.organizer-profile-pending-review',
            with: [
                'organizer' => $this->organizer,
            ]
        );
    }
}
