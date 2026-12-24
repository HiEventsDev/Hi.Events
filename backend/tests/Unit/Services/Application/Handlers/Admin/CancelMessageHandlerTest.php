<?php

namespace Tests\Unit\Services\Application\Handlers\Admin;

use HiEvents\DomainObjects\MessageDomainObject;
use HiEvents\DomainObjects\Status\MessageStatus;
use HiEvents\Exceptions\ResourceNotFoundException;
use HiEvents\Repository\Interfaces\MessageRepositoryInterface;
use HiEvents\Services\Application\Handlers\Admin\CancelMessageHandler;
use Illuminate\Validation\ValidationException;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CancelMessageHandlerTest extends TestCase
{
    private const array CANCELLABLE_CONDITION = ['status', 'in', ['PENDING_REVIEW', 'SCHEDULED']];

    private MessageRepositoryInterface|MockInterface $messageRepository;

    private CancelMessageHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->messageRepository = Mockery::mock(MessageRepositoryInterface::class);
        $this->handler = new CancelMessageHandler($this->messageRepository);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public static function cancellableStatuses(): array
    {
        return [
            'pending review' => [MessageStatus::PENDING_REVIEW],
            'scheduled' => [MessageStatus::SCHEDULED],
        ];
    }

    #[DataProvider('cancellableStatuses')]
    public function test_cancels_a_cancellable_message(MessageStatus $status): void
    {
        $cancelled = $this->makeMessage(MessageStatus::CANCELLED);

        $this->messageRepository->shouldReceive('findFirst')
            ->with(1)
            ->twice()
            ->andReturn($this->makeMessage($status), $cancelled);
        $this->messageRepository->shouldReceive('updateWhere')
            ->once()
            ->with(
                ['status' => MessageStatus::CANCELLED->name],
                ['id' => 1, self::CANCELLABLE_CONDITION],
            )
            ->andReturn(1);

        $this->assertSame($cancelled, $this->handler->handle(1));
    }

    public function test_refuses_a_message_that_was_already_sent(): void
    {
        $this->messageRepository->shouldReceive('findFirst')->with(1)->andReturn($this->makeMessage(MessageStatus::SENT));
        $this->messageRepository->shouldNotReceive('updateWhere');

        $this->expectException(ValidationException::class);

        $this->handler->handle(1);
    }

    public function test_refuses_when_the_status_changed_before_the_update(): void
    {
        $this->messageRepository->shouldReceive('findFirst')->with(1)->andReturn($this->makeMessage(MessageStatus::PENDING_REVIEW));
        $this->messageRepository->shouldReceive('updateWhere')->once()->andReturn(0);

        $this->expectException(ValidationException::class);

        $this->handler->handle(1);
    }

    public function test_throws_when_the_message_does_not_exist(): void
    {
        $this->messageRepository->shouldReceive('findFirst')->with(1)->andReturnNull();

        $this->expectException(ResourceNotFoundException::class);

        $this->handler->handle(1);
    }

    private function makeMessage(MessageStatus $status): MessageDomainObject
    {
        return (new MessageDomainObject)
            ->setId(1)
            ->setEventId(10)
            ->setStatus($status->name);
    }
}
