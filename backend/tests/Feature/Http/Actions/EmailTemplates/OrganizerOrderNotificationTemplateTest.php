<?php

namespace Tests\Feature\Http\Actions\EmailTemplates;

use HiEvents\DomainObjects\Enums\EmailTemplateType;
use HiEvents\Repository\Interfaces\EmailTemplateRepositoryInterface;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsAsAccountUsers;
use Tests\TestCase;

class OrganizerOrderNotificationTemplateTest extends TestCase
{
    use ActsAsAccountUsers;
    use DatabaseTransactions;

    public function test_the_new_type_can_be_created_previewed_and_resolved_with_event_precedence(): void
    {
        [$owner, $accountId] = $this->createAccountOwner();
        DB::table('accounts')->where('id', $accountId)->update(['account_verified_at' => now(), 'is_manually_verified' => true]);
        $organizerId = $this->createOrganizer($accountId);
        $eventId = $this->createEvent($accountId, $organizerId);
        $headers = $this->headersFor($owner, $accountId);
        $type = EmailTemplateType::ORGANIZER_ORDER_NOTIFICATION;
        $repository = $this->app->make(EmailTemplateRepositoryInterface::class);
        $payload = [
            'template_type' => $type->value,
            'subject' => 'Nouvelle commande {{ order.number }}',
            'body' => '<p>{{ order.email }}</p><p>{{ order.status }}</p>',
            'ctaLabel' => 'Voir la commande',
        ];

        $this->getJson('/email-templates/defaults', $headers)->assertOk()
            ->assertJsonPath($type->value.'.cta.url_token', 'order.url');
        $tokens = $this->getJson('/email-templates/tokens/'.$type->value, $headers)->assertOk()->json('tokens');
        $this->assertContains('{{ order.phone }}', array_column($tokens, 'token'));
        $this->assertContains('{{ order.status }}', array_column($tokens, 'token'));

        $organizerTemplate = $this->postJson("/organizers/{$organizerId}/email-templates", $payload, $headers)->assertCreated()->json('data');
        $this->assertSame($organizerTemplate['id'], $repository->findByTypeWithFallback($type, $accountId, $eventId, $organizerId)->getId());

        $eventTemplate = $this->postJson("/events/{$eventId}/email-templates", $payload, $headers)->assertCreated()->json('data');
        $this->assertSame($eventTemplate['id'], $repository->findByTypeWithFallback($type, $accountId, $eventId, $organizerId)->getId());
        $this->assertNull($repository->findByTypeWithFallback($type, $accountId + 1000, $eventId, $organizerId));

        $preview = $this->postJson("/events/{$eventId}/email-templates/preview", $payload, $headers)->assertOk();
        $this->assertStringContainsString('john@example.com', $preview->json('body'));
        $this->assertStringContainsString('/manage/event/123/orders#order-456', $preview->json('body'));

        $this->putJson("/events/{$eventId}/email-templates/{$eventTemplate['id']}", array_merge($payload, ['isActive' => false]), $headers)->assertOk();
        $this->assertSame($organizerTemplate['id'], $repository->findByTypeWithFallback($type, $accountId, $eventId, $organizerId)->getId());
        $this->deleteJson("/organizers/{$organizerId}/email-templates/{$organizerTemplate['id']}", [], $headers)->assertNoContent();
        $this->assertNull($repository->findByTypeWithFallback($type, $accountId, $eventId, $organizerId));
    }
}
