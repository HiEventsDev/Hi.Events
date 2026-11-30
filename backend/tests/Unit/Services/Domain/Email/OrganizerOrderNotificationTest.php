<?php

namespace Tests\Unit\Services\Domain\Email;

use HiEvents\DomainObjects\EmailTemplateDomainObject;
use HiEvents\DomainObjects\Enums\EmailTemplateType;
use HiEvents\DomainObjects\Enums\PaymentProviders;
use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\EventSettingDomainObject;
use HiEvents\DomainObjects\OrderDomainObject;
use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\DomainObjects\Status\OrderStatus;
use HiEvents\Mail\Organizer\OrderSummaryForOrganizer;
use HiEvents\Repository\Interfaces\EmailTemplateRepositoryInterface;
use HiEvents\Services\Domain\Email\EmailContextHtmlEscaper;
use HiEvents\Services\Domain\Email\EmailTemplateService;
use HiEvents\Services\Domain\Email\EmailTokenContextBuilder;
use HiEvents\Services\Domain\Email\MailBuilderService;
use HiEvents\Services\Domain\Lineup\EmailLineupHighlightsService;
use HiEvents\Services\Domain\Order\OfflinePaymentInstructionsRenderService;
use HiEvents\Services\Infrastructure\Email\LiquidTemplateRenderer;
use HiEvents\Services\Infrastructure\HtmlPurifier\HtmlPurifierService;
use HTMLPurifier;
use Mockery;
use Tests\TestCase;

class OrganizerOrderNotificationTest extends TestCase
{
    public function test_the_notification_has_editable_defaults_and_an_order_management_cta(): void
    {
        $type = EmailTemplateType::tryFrom('organizer_order_notification');
        $this->assertNotNull($type);

        [$service] = $this->services();
        $default = $service->getDefaultTemplate($type);
        $preview = $service->previewTemplate($default['subject'], $default['body'], $type, $default['cta']);

        $this->assertSame('order.url', $type->ctaUrlToken());
        $this->assertStringContainsString('Summer Music Festival', $preview['subject']);
        $this->assertStringContainsString('john@example.com', $preview['body']);
        $this->assertStringContainsString('/manage/event/', $preview['body']);
        $this->assertStringNotContainsString('{{', $preview['body']);
    }

    public function test_custom_notifications_render_buyer_details_and_link_to_order_management(): void
    {
        $template = (new EmailTemplateDomainObject)
            ->setSubject('Nouvelle commande pour {{ event.title }}')
            ->setBody('<p>{{ order.first_name }} {{ order.last_name }}: {{ order.email }} / {{ order.phone }}</p><p>{{ order.status }}</p>')
            ->setCta(['label' => 'Voir la commande', 'url_token' => 'order.url']);
        [, $builder, $repository] = $this->services();
        $repository->shouldReceive('findByTypeWithFallback')->once()
            ->with(EmailTemplateType::from('organizer_order_notification'), 1, 10, 2)
            ->andReturn($template);
        [$order, $event] = $this->fixtures();

        $mail = $builder->buildOrganizerOrderNotificationMail($order, $event);

        $this->assertSame('Nouvelle commande pour Summer Session', $mail->envelope()->subject);
        $content = $mail->content();
        $this->assertSame('emails.custom-template', $content->markdown);
        $this->assertStringContainsString('Jane Buyer: buyer@example.com / +441234567890', $content->with['renderedBody']);
        $this->assertStringContainsString('Completed', $content->with['renderedBody']);
        $this->assertStringEndsWith('/manage/event/10/orders#order-30', $content->with['renderedCta']['url']);
        $this->assertFalse($mail->isSentToBuyers());
    }

    public function test_no_active_template_keeps_the_existing_notification(): void
    {
        [, $builder, $repository] = $this->services();
        $repository->shouldReceive('findByTypeWithFallback')->once()->andReturn(null);
        [$order, $event] = $this->fixtures();

        $mail = $builder->buildOrganizerOrderNotificationMail($order, $event);
        $original = new OrderSummaryForOrganizer($order, $event);

        $this->assertSame($original->envelope()->subject, $mail->envelope()->subject);
        $this->assertSame($original->content()->markdown, $mail->content()->markdown);
        $this->assertSame($original->content()->with['orderUrl'], $mail->content()->with['orderUrl']);
    }

    public function test_the_editable_default_keeps_the_offline_payment_warning(): void
    {
        [$service, $builder, $repository] = $this->services();
        $default = $service->getDefaultTemplate(EmailTemplateType::ORGANIZER_ORDER_NOTIFICATION);
        $template = (new EmailTemplateDomainObject)->setSubject($default['subject'])->setBody($default['body'])->setCta($default['cta']);
        $repository->shouldReceive('findByTypeWithFallback')->once()->andReturn($template);
        [$order, $event] = $this->fixtures();
        $order->setStatus(OrderStatus::AWAITING_OFFLINE_PAYMENT->name);

        $body = $builder->buildOrganizerOrderNotificationMail($order, $event)->content()->with['renderedBody'];

        $this->assertStringContainsString('This order is pending payment.', $body);
        $this->assertStringContainsString('ORD-123', $body);
        $this->assertStringContainsString('buyer@example.com', $body);
    }

    public function test_custom_notification_context_is_escaped_and_uses_the_recipient_locale(): void
    {
        [, $builder, $repository] = $this->services();
        $template = (new EmailTemplateDomainObject)->setSubject('Commande')
            ->setBody('<p>{{ order.first_name }}</p><p>{{ order.status }}</p>');
        $repository->shouldReceive('findByTypeWithFallback')->once()->andReturn($template);
        [$order, $event] = $this->fixtures();
        $order->setFirstName('<img src=x onerror=alert(1)>');
        $this->app->setLocale('en');

        $body = $builder->buildOrganizerOrderNotificationMail($order, $event, 'fr')->content()->with['renderedBody'];

        $this->assertStringNotContainsString('<img', $body);
        $this->assertStringContainsString('&lt;img', $body);
        $this->assertStringContainsString(__('Completed', [], 'fr'), $body);
        $this->assertSame('en', $this->app->getLocale());
    }

    public function test_queued_notifications_without_the_new_property_still_use_the_default(): void
    {
        [$order, $event] = $this->fixtures();
        $mail = new OrderSummaryForOrganizer($order, $event);
        $properties = $mail->__serialize();
        unset($properties["\0".OrderSummaryForOrganizer::class."\0renderedTemplate"]);
        $restored = (new \ReflectionClass(OrderSummaryForOrganizer::class))->newInstanceWithoutConstructor();
        $restored->__unserialize($properties);

        $this->assertSame($mail->envelope()->subject, $restored->envelope()->subject);
        $this->assertSame('emails.orders.organizer.summary-for-organizer', $restored->content()->markdown);
    }

    private function services(): array
    {
        $repository = Mockery::mock(EmailTemplateRepositoryInterface::class);
        $renderer = new LiquidTemplateRenderer;
        $purifier = new HtmlPurifierService(new HTMLPurifier);
        $escaper = new EmailContextHtmlEscaper;
        $contextBuilder = new EmailTokenContextBuilder($renderer, $purifier, $escaper);
        $service = new EmailTemplateService($repository, $renderer, $contextBuilder, $escaper, $purifier);
        $builder = new MailBuilderService($service, $contextBuilder,
            new OfflinePaymentInstructionsRenderService($contextBuilder), Mockery::mock(EmailLineupHighlightsService::class));

        return [$service, $builder, $repository];
    }

    private function fixtures(): array
    {
        $organizer = (new OrganizerDomainObject)->setId(2)->setName('Organizer')->setEmail('organizer@example.com');
        $settings = (new EventSettingDomainObject)->setSupportEmail('support@example.com');
        $event = (new EventDomainObject)->setId(10)->setAccountId(1)->setTitle('Summer Session')
            ->setCurrency('GBP')->setTimezone('UTC')->setOrganizer($organizer)->setEventSettings($settings);
        $order = (new OrderDomainObject)->setId(30)->setEventId(10)->setShortId('buyer-link')->setPublicId('ORD-123')
            ->setFirstName('Jane')->setLastName('Buyer')->setEmail('buyer@example.com')->setPhone('+441234567890')
            ->setTotalGross(25)->setCurrency('GBP')->setLocale('en')->setCreatedAt('2026-11-01 12:00:00')
            ->setStatus(OrderStatus::COMPLETED->name)->setPaymentProvider(PaymentProviders::STRIPE->value)->setOrderItems(collect());

        return [$order, $event];
    }
}
