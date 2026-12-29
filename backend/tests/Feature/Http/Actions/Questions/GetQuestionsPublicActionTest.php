<?php

namespace Tests\Feature\Http\Actions\Questions;

use HiEvents\DomainObjects\Status\EventStatus;
use HiEvents\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\ActsAsAccountUsers;
use Tests\Feature\Support\InsertsRecurringEventRows;
use Tests\TestCase;

class GetQuestionsPublicActionTest extends TestCase
{
    use ActsAsAccountUsers;
    use DatabaseTransactions;
    use InsertsRecurringEventRows;

    protected function setUp(): void
    {
        parent::setUp();

        $this->insertAccountAndOrganizer();
        $this->eventId = $this->insertEvent();
        DB::table('questions')->insert([
            'event_id' => $this->eventId,
            'title' => 'Dietary needs',
            'type' => 'SINGLE_LINE_TEXT',
            'belongs_to' => 'ORDER',
            'required' => false,
            'is_hidden' => false,
            'order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    #[TestWith([EventStatus::DRAFT])]
    #[TestWith([EventStatus::ARCHIVED])]
    #[TestWith([EventStatus::PENDING_MANUAL_REVIEW])]
    public function test_the_questions_of_an_event_that_is_not_live_are_not_public(EventStatus $status): void
    {
        $this->setEventStatus($status);

        $this->getJson($this->questionsUrl())->assertNotFound();
    }

    public function test_the_questions_of_a_live_event_are_public(): void
    {
        $this->setEventStatus(EventStatus::LIVE);

        $this->getJson($this->questionsUrl())->assertOk()->assertJsonPath('data.0.title', 'Dietary needs');
    }

    public function test_the_organizer_can_preview_the_questions_of_a_draft(): void
    {
        $this->setEventStatus(EventStatus::DRAFT);

        $this->getJson($this->questionsUrl(), $this->headersFor(User::find($this->userId), $this->accountId))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    private function setEventStatus(EventStatus $status): void
    {
        DB::table('events')->where('id', $this->eventId)->update(['status' => $status->name]);
    }

    private function questionsUrl(): string
    {
        return "/public/events/{$this->eventId}/questions";
    }
}
