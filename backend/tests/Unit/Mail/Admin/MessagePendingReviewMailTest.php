<?php

namespace Tests\Unit\Mail\Admin;

use HiEvents\DomainObjects\AccountDomainObject;
use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\MessageDomainObject;
use HiEvents\Mail\Admin\MessagePendingReviewMail;
use Tests\TestCase;

class MessagePendingReviewMailTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.frontend_url' => 'https://app.example.com']);
    }

    public function test_an_established_account_shows_the_automatic_check_reasons_without_eligibility_failures(): void
    {
        $html = $this->mail(
            aiReview: ['decision' => 'NEEDS_PERSON', 'confidence' => 0.9, 'reasons' => ['The body is placeholder text']],
            failures: [],
        )->render();

        $this->assertStringContainsString('The body is placeholder text', $html);
        $this->assertStringContainsString('Automatic check', $html);
        $this->assertStringNotContainsString('Eligibility Failures', $html);
    }

    public function test_a_new_account_lists_its_eligibility_failures(): void
    {
        $html = $this->mail(aiReview: null, failures: ['no_paid_orders'])->render();

        $this->assertStringContainsString('No completed paid orders on this account', $html);
        $this->assertStringNotContainsString('Automatic check', $html);
    }

    public function test_sender_text_and_check_reasons_cannot_become_links(): void
    {
        $html = $this->mail(
            aiReview: ['decision' => 'NEEDS_PERSON', 'confidence' => 0.4, 'reasons' => ['Links to [your refund](https://evil.example/reason)']],
            failures: [],
            subject: '[Verify your account](https://evil.example/subject)',
        )->render();

        $this->assertStringNotContainsString('href="https://evil.example/reason"', $html);
        $this->assertStringNotContainsString('href="https://evil.example/subject"', $html);
        $this->assertStringContainsString('[Verify your account](https://evil.example/subject)', $html);
    }

    private function mail(?array $aiReview, array $failures, string $subject = 'Doors open at 7'): MessagePendingReviewMail
    {
        $message = (new MessageDomainObject)
            ->setId(55)
            ->setSubject($subject)
            ->setAiReview($aiReview);

        $event = (new EventDomainObject)->setId(9)->setTitle('Summer Social');
        $account = (new AccountDomainObject)->setId(3)->setName('Acme Events');

        return new MessagePendingReviewMail($message, $event, $account, $failures);
    }
}
