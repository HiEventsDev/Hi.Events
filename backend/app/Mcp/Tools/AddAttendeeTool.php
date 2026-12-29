<?php

namespace HiEvents\Mcp\Tools;

use HiEvents\DomainObjects\Status\AttendeeStatus;
use HiEvents\Http\Actions\Attendees\CreateAttendeeAction;
use HiEvents\Http\Actions\Attendees\GetAttendeeAction;
use HiEvents\Http\Actions\Attendees\ResendAttendeeTicketAction;
use HiEvents\Locale;
use HiEvents\Mcp\Tools\Support\SalesPresenter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('add_attendee')]
#[Title('Add complimentary attendee')]
#[Description('Adds a complimentary attendee to an event, e.g. a guest-list name or a speaker pass, as a free manual order. Uses up one of the ticket\'s available places and never oversells. By default the attendee is emailed their ticket and order summary; an email address gets at most 5 emails from these tools every 10 minutes. Tiered tickets use their first tier unless a tier is given. Repeating an identical call within 2 minutes returns the attendee already added, with already_added true, instead of adding a second one; if the first call did not email the ticket and the repeat asks for it, the ticket is emailed then. Seated tickets can only be added from the dashboard.')]
#[IsDestructive]
#[IsOpenWorld]
class AddAttendeeTool extends WriteApiTool
{
    public const DEFAULT_LOCALE = 'en';

    public const REPEAT_WINDOW_SECONDS = 120;

    public function schema(JsonSchema $schema): array
    {
        return [
            'event_id' => $schema->integer()->description('The event id.')->required(),
            'ticket_id' => $schema->integer()->description('The ticket to issue.')->required(),
            'tier_id' => $schema->integer()->description('The price tier, for tiered tickets.'),
            'date_id' => $schema->integer()->description('The date, for recurring events.'),
            'first_name' => $schema->string()->required(),
            'last_name' => $schema->string()->required(),
            'email' => $schema->string()->description('Where the ticket is sent.')->required(),
            'send_ticket' => $schema->boolean()->description('Email the attendee their ticket. Defaults to true.'),
            'locale' => $schema->string()->enum(Locale::getSupportedLocales())->description('Language of the ticket email. Defaults to en.'),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate([
            'event_id' => 'required|integer|min:1',
            'ticket_id' => 'required|integer|min:1',
            'tier_id' => 'nullable|integer|min:1',
            'date_id' => 'nullable|integer|min:1',
            'first_name' => 'required|string',
            'last_name' => 'required|string',
            'email' => 'required|string',
            'send_ticket' => 'nullable|boolean',
            'locale' => ['nullable', Rule::in(Locale::getSupportedLocales())],
        ]);

        $sendTicket = (bool) ($validated['send_ticket'] ?? true);
        $repeatKey = $this->repeatKey($request, $validated);

        if ($alreadyAdded = $this->alreadyAddedResponse($request, $repeatKey, (int) $validated['event_id'], $sendTicket)) {
            return $alreadyAdded;
        }

        if ($sendTicket && $overBudget = $this->emailBudgetResponse($validated['email'])) {
            return $overBudget;
        }

        if ($limited = $this->writeLimitResponse($request)) {
            return $limited;
        }

        $eventId = (int) $validated['event_id'];
        $event = $this->getEvent($eventId);

        if (! $event->isSuccessful()) {
            return $this->errorResponse($event);
        }

        $response = $this->api->send('POST', CreateAttendeeAction::class, ['event_id' => $eventId], array_filter([
            'product_id' => (int) $validated['ticket_id'],
            'product_price_id' => $validated['tier_id'] ?? null,
            'event_occurrence_id' => $validated['date_id'] ?? null,
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'email' => $validated['email'],
            'amount_paid' => 0,
            'send_confirmation_email' => $sendTicket,
            'locale' => $validated['locale'] ?? self::DEFAULT_LOCALE,
            'override_capacity' => false,
        ], static fn (mixed $value): bool => $value !== null));

        if (! $response->isSuccessful()) {
            return $this->errorResponse($response);
        }

        if ($sendTicket) {
            $this->spendEmailBudget($validated['email']);
        }

        $this->rememberAttendee($repeatKey, $response->data()['id'], $sendTicket);

        return Response::structured([
            'attendee' => SalesPresenter::attendee($response->data(), $event->data()['timezone']),
            'already_added' => false,
        ]);
    }

    private function alreadyAddedResponse(Request $request, string $repeatKey, int $eventId, bool $sendTicket): Response|ResponseFactory|null
    {
        $added = Cache::get($repeatKey);

        if ($added === null) {
            return null;
        }

        $attendeeId = (int) $added['attendee_id'];

        $attendee = $this->api->get(GetAttendeeAction::class, ['event_id' => $eventId, 'attendee_id' => $attendeeId]);
        $event = $this->getEvent($eventId);

        if (! $attendee->isSuccessful() || ! $event->isSuccessful() || ($attendee->data()['status'] ?? null) === AttendeeStatus::CANCELLED->name) {
            return null;
        }

        if ($sendTicket && ! $added['ticket_sent']) {
            if ($notSent = $this->sendTicket($request, $eventId, $attendeeId, (string) $attendee->data()['email'])) {
                return $notSent;
            }

            $this->rememberAttendee($repeatKey, $attendeeId, ticketSent: true);
        }

        return Response::structured([
            'attendee' => SalesPresenter::attendee($attendee->data(), $event->data()['timezone']),
            'already_added' => true,
        ]);
    }

    private function sendTicket(Request $request, int $eventId, int $attendeeId, string $email): ?Response
    {
        if ($refused = $this->emailBudgetResponse($email) ?? $this->writeLimitResponse($request)) {
            return $refused;
        }

        $response = $this->api->send('POST', ResendAttendeeTicketAction::class, ['event_id' => $eventId, 'attendee_public_id' => $attendeeId]);

        if (! $response->isSuccessful()) {
            return $this->errorResponse($response);
        }

        $this->spendEmailBudget($email);

        return null;
    }

    private function rememberAttendee(string $repeatKey, int $attendeeId, bool $ticketSent): void
    {
        Cache::put($repeatKey, ['attendee_id' => $attendeeId, 'ticket_sent' => $ticketSent], self::REPEAT_WINDOW_SECONDS);
    }

    private function repeatKey(Request $request, array $validated): string
    {
        return 'mcp-added-attendee:'.hash('sha256', json_encode([
            $request->user()?->getAuthIdentifier(),
            $request->user()?->currentAccessToken()?->getKey(),
            (int) $validated['event_id'],
            (int) $validated['ticket_id'],
            $validated['tier_id'] ?? null,
            $validated['date_id'] ?? null,
            mb_strtolower(trim($validated['first_name'])),
            mb_strtolower(trim($validated['last_name'])),
            mb_strtolower(trim($validated['email'])),
        ]));
    }
}
