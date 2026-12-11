<?php

declare(strict_types=1);

namespace HiEvents\Providers;

use HiEvents\Enterprise\BoxOffice\Repository\Eloquent\BoxOfficeRepository;
use HiEvents\Enterprise\BoxOffice\Repository\Eloquent\StripeTerminalReaderRepository;
use HiEvents\Enterprise\BoxOffice\Repository\Interfaces\BoxOfficeRepositoryInterface;
use HiEvents\Enterprise\BoxOffice\Repository\Interfaces\StripeTerminalReaderRepositoryInterface;
use HiEvents\Enterprise\Crm\Repository\Eloquent\CrmAutomationRepository;
use HiEvents\Enterprise\Crm\Repository\Eloquent\CrmBulkOperationRepository;
use HiEvents\Enterprise\Crm\Repository\Eloquent\CrmCampaignRepository;
use HiEvents\Enterprise\Crm\Repository\Eloquent\CrmCampaignTemplateRepository;
use HiEvents\Enterprise\Crm\Repository\Eloquent\CrmContactActivityRepository;
use HiEvents\Enterprise\Crm\Repository\Eloquent\CrmContactNoteRepository;
use HiEvents\Enterprise\Crm\Repository\Eloquent\CrmContactRepository;
use HiEvents\Enterprise\Crm\Repository\Eloquent\CrmImportRepository;
use HiEvents\Enterprise\Crm\Repository\Eloquent\CrmInsightsRepository;
use HiEvents\Enterprise\Crm\Repository\Eloquent\CrmOrganizerStateRepository;
use HiEvents\Enterprise\Crm\Repository\Eloquent\CrmPendingSubscriptionRepository;
use HiEvents\Enterprise\Crm\Repository\Eloquent\CrmProjectionRepository;
use HiEvents\Enterprise\Crm\Repository\Eloquent\CrmSegmentRepository;
use HiEvents\Enterprise\Crm\Repository\Eloquent\CrmSignupFormRepository;
use HiEvents\Enterprise\Crm\Repository\Eloquent\CrmSmsConnectionRepository;
use HiEvents\Enterprise\Crm\Repository\Eloquent\CrmSuppressionRepository;
use HiEvents\Enterprise\Crm\Repository\Eloquent\CrmTagRepository;
use HiEvents\Enterprise\Crm\Repository\Interfaces\CrmAutomationRepositoryInterface;
use HiEvents\Enterprise\Crm\Repository\Interfaces\CrmBulkOperationRepositoryInterface;
use HiEvents\Enterprise\Crm\Repository\Interfaces\CrmCampaignRepositoryInterface;
use HiEvents\Enterprise\Crm\Repository\Interfaces\CrmCampaignTemplateRepositoryInterface;
use HiEvents\Enterprise\Crm\Repository\Interfaces\CrmContactActivityRepositoryInterface;
use HiEvents\Enterprise\Crm\Repository\Interfaces\CrmContactNoteRepositoryInterface;
use HiEvents\Enterprise\Crm\Repository\Interfaces\CrmContactRepositoryInterface;
use HiEvents\Enterprise\Crm\Repository\Interfaces\CrmImportRepositoryInterface;
use HiEvents\Enterprise\Crm\Repository\Interfaces\CrmInsightsRepositoryInterface;
use HiEvents\Enterprise\Crm\Repository\Interfaces\CrmOrganizerStateRepositoryInterface;
use HiEvents\Enterprise\Crm\Repository\Interfaces\CrmPendingSubscriptionRepositoryInterface;
use HiEvents\Enterprise\Crm\Repository\Interfaces\CrmProjectionRepositoryInterface;
use HiEvents\Enterprise\Crm\Repository\Interfaces\CrmSegmentRepositoryInterface;
use HiEvents\Enterprise\Crm\Repository\Interfaces\CrmSignupFormRepositoryInterface;
use HiEvents\Enterprise\Crm\Repository\Interfaces\CrmSmsConnectionRepositoryInterface;
use HiEvents\Enterprise\Crm\Repository\Interfaces\CrmSuppressionRepositoryInterface;
use HiEvents\Enterprise\Crm\Repository\Interfaces\CrmTagRepositoryInterface;
use HiEvents\Enterprise\Seating\Repository\Eloquent\EventSeatMapBandProductRepository;
use HiEvents\Enterprise\Seating\Repository\Eloquent\EventSeatMapRepository;
use HiEvents\Enterprise\Seating\Repository\Eloquent\SeatClaimRepository;
use HiEvents\Enterprise\Seating\Repository\Eloquent\SeatMapRepository;
use HiEvents\Enterprise\Seating\Repository\Interfaces\EventSeatMapBandProductRepositoryInterface;
use HiEvents\Enterprise\Seating\Repository\Interfaces\EventSeatMapRepositoryInterface;
use HiEvents\Enterprise\Seating\Repository\Interfaces\SeatClaimRepositoryInterface;
use HiEvents\Enterprise\Seating\Repository\Interfaces\SeatMapRepositoryInterface;
use HiEvents\Enterprise\Sso\Repository\Eloquent\AccountSsoConnectionRepository;
use HiEvents\Enterprise\Sso\Repository\Eloquent\AccountSsoDomainRepository;
use HiEvents\Enterprise\Sso\Repository\Interfaces\AccountSsoConnectionRepositoryInterface;
use HiEvents\Enterprise\Sso\Repository\Interfaces\AccountSsoDomainRepositoryInterface;
use HiEvents\Repository\Eloquent\AccountAttributionRepository;
use HiEvents\Repository\Eloquent\AccountConfigurationRepository;
use HiEvents\Repository\Eloquent\AccountDeletionRequestRepository;
use HiEvents\Repository\Eloquent\AccountFeatureFlagOverrideRepository;
use HiEvents\Repository\Eloquent\AccountLifecycleNudgeRepository;
use HiEvents\Repository\Eloquent\AccountMessagingTierRepository;
use HiEvents\Repository\Eloquent\AccountRepository;
use HiEvents\Repository\Eloquent\AccountSubscriptionRepository;
use HiEvents\Repository\Eloquent\AccountUserAccessGrantRepository;
use HiEvents\Repository\Eloquent\AccountUserPermissionRepository;
use HiEvents\Repository\Eloquent\AccountUserRepository;
use HiEvents\Repository\Eloquent\AffiliateRepository;
use HiEvents\Repository\Eloquent\AnnouncementRepository;
use HiEvents\Repository\Eloquent\AnnouncementUserRepository;
use HiEvents\Repository\Eloquent\AttendeeCheckInRepository;
use HiEvents\Repository\Eloquent\AttendeeRepository;
use HiEvents\Repository\Eloquent\CapacityAssignmentRepository;
use HiEvents\Repository\Eloquent\CheckInListRepository;
use HiEvents\Repository\Eloquent\EmailDeliveryRepository;
use HiEvents\Repository\Eloquent\EmailTemplateRepository;
use HiEvents\Repository\Eloquent\EventDailyStatisticRepository;
use HiEvents\Repository\Eloquent\EventLineupEntryRepository;
use HiEvents\Repository\Eloquent\EventLocationRepository;
use HiEvents\Repository\Eloquent\EventOccurrenceDailyStatisticRepository;
use HiEvents\Repository\Eloquent\EventOccurrenceRepository;
use HiEvents\Repository\Eloquent\EventOccurrenceStatisticRepository;
use HiEvents\Repository\Eloquent\EventRepository;
use HiEvents\Repository\Eloquent\EventScheduleItemPerformerRepository;
use HiEvents\Repository\Eloquent\EventScheduleItemRepository;
use HiEvents\Repository\Eloquent\EventSettingsRepository;
use HiEvents\Repository\Eloquent\EventSpaceRepository;
use HiEvents\Repository\Eloquent\EventSpamCheckRepository;
use HiEvents\Repository\Eloquent\EventStatisticRepository;
use HiEvents\Repository\Eloquent\FeatureFlagRepository;
use HiEvents\Repository\Eloquent\FeatureTipDismissalRepository;
use HiEvents\Repository\Eloquent\ImageRepository;
use HiEvents\Repository\Eloquent\InvoiceRepository;
use HiEvents\Repository\Eloquent\LifecycleEmailTemplateRepository;
use HiEvents\Repository\Eloquent\LocationRepository;
use HiEvents\Repository\Eloquent\MessageRepository;
use HiEvents\Repository\Eloquent\OauthClientRepository;
use HiEvents\Repository\Eloquent\OauthConnectionRepository;
use HiEvents\Repository\Eloquent\OauthRefreshTokenRepository;
use HiEvents\Repository\Eloquent\OrderApplicationFeeRepository;
use HiEvents\Repository\Eloquent\OrderAuditLogRepository;
use HiEvents\Repository\Eloquent\OrderItemRepository;
use HiEvents\Repository\Eloquent\OrderPaymentPlatformFeeRepository;
use HiEvents\Repository\Eloquent\OrderRefundRepository;
use HiEvents\Repository\Eloquent\OrderRepository;
use HiEvents\Repository\Eloquent\OrganizerConfigurationRepository;
use HiEvents\Repository\Eloquent\OrganizerRepository;
use HiEvents\Repository\Eloquent\OrganizerSettingsRepository;
use HiEvents\Repository\Eloquent\OrganizerSpamCheckRepository;
use HiEvents\Repository\Eloquent\OrganizerStripePlatformRepository;
use HiEvents\Repository\Eloquent\OrganizerVatSettingRepository;
use HiEvents\Repository\Eloquent\OutgoingMessageRepository;
use HiEvents\Repository\Eloquent\PasswordResetRepository;
use HiEvents\Repository\Eloquent\PasswordResetTokenRepository;
use HiEvents\Repository\Eloquent\PersonalAccessTokenRepository;
use HiEvents\Repository\Eloquent\ProductCategoryRepository;
use HiEvents\Repository\Eloquent\ProductOccurrenceVisibilityRepository;
use HiEvents\Repository\Eloquent\ProductPriceOccurrenceOverrideRepository;
use HiEvents\Repository\Eloquent\ProductPriceRepository;
use HiEvents\Repository\Eloquent\ProductRepository;
use HiEvents\Repository\Eloquent\ProfileRepository;
use HiEvents\Repository\Eloquent\PromoCodeRepository;
use HiEvents\Repository\Eloquent\QuestionAndAnswerViewRepository;
use HiEvents\Repository\Eloquent\QuestionAnswerRepository;
use HiEvents\Repository\Eloquent\QuestionRepository;
use HiEvents\Repository\Eloquent\SelfServiceVerificationRepository;
use HiEvents\Repository\Eloquent\StripeCustomerRepository;
use HiEvents\Repository\Eloquent\StripePaymentsRepository;
use HiEvents\Repository\Eloquent\StripePayoutsRepository;
use HiEvents\Repository\Eloquent\SuspiciousActivityRepository;
use HiEvents\Repository\Eloquent\TaxAndFeeRepository;
use HiEvents\Repository\Eloquent\TicketLookupTokenRepository;
use HiEvents\Repository\Eloquent\TicketResaleListingRepository;
use HiEvents\Repository\Eloquent\TicketTransferRepository;
use HiEvents\Repository\Eloquent\UserIdentityRepository;
use HiEvents\Repository\Eloquent\UserRepository;
use HiEvents\Repository\Eloquent\UserTrustedDeviceRepository;
use HiEvents\Repository\Eloquent\WaitlistEntryRepository;
use HiEvents\Repository\Eloquent\WebhookLogRepository;
use HiEvents\Repository\Eloquent\WebhookRepository;
use HiEvents\Repository\Eloquent\WidgetRepository;
use HiEvents\Repository\Interfaces\AccountAttributionRepositoryInterface;
use HiEvents\Repository\Interfaces\AccountConfigurationRepositoryInterface;
use HiEvents\Repository\Interfaces\AccountDeletionRequestRepositoryInterface;
use HiEvents\Repository\Interfaces\AccountFeatureFlagOverrideRepositoryInterface;
use HiEvents\Repository\Interfaces\AccountLifecycleNudgeRepositoryInterface;
use HiEvents\Repository\Interfaces\AccountMessagingTierRepositoryInterface;
use HiEvents\Repository\Interfaces\AccountRepositoryInterface;
use HiEvents\Repository\Interfaces\AccountSubscriptionRepositoryInterface;
use HiEvents\Repository\Interfaces\AccountUserAccessGrantRepositoryInterface;
use HiEvents\Repository\Interfaces\AccountUserPermissionRepositoryInterface;
use HiEvents\Repository\Interfaces\AccountUserRepositoryInterface;
use HiEvents\Repository\Interfaces\AffiliateRepositoryInterface;
use HiEvents\Repository\Interfaces\AnnouncementRepositoryInterface;
use HiEvents\Repository\Interfaces\AnnouncementUserRepositoryInterface;
use HiEvents\Repository\Interfaces\AttendeeCheckInRepositoryInterface;
use HiEvents\Repository\Interfaces\AttendeeRepositoryInterface;
use HiEvents\Repository\Interfaces\CapacityAssignmentRepositoryInterface;
use HiEvents\Repository\Interfaces\CheckInListRepositoryInterface;
use HiEvents\Repository\Interfaces\EmailDeliveryRepositoryInterface;
use HiEvents\Repository\Interfaces\EmailTemplateRepositoryInterface;
use HiEvents\Repository\Interfaces\EventDailyStatisticRepositoryInterface;
use HiEvents\Repository\Interfaces\EventLineupEntryRepositoryInterface;
use HiEvents\Repository\Interfaces\EventLocationRepositoryInterface;
use HiEvents\Repository\Interfaces\EventOccurrenceDailyStatisticRepositoryInterface;
use HiEvents\Repository\Interfaces\EventOccurrenceRepositoryInterface;
use HiEvents\Repository\Interfaces\EventOccurrenceStatisticRepositoryInterface;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Repository\Interfaces\EventScheduleItemPerformerRepositoryInterface;
use HiEvents\Repository\Interfaces\EventScheduleItemRepositoryInterface;
use HiEvents\Repository\Interfaces\EventSettingsRepositoryInterface;
use HiEvents\Repository\Interfaces\EventSpaceRepositoryInterface;
use HiEvents\Repository\Interfaces\EventSpamCheckRepositoryInterface;
use HiEvents\Repository\Interfaces\EventStatisticRepositoryInterface;
use HiEvents\Repository\Interfaces\FeatureFlagRepositoryInterface;
use HiEvents\Repository\Interfaces\FeatureTipDismissalRepositoryInterface;
use HiEvents\Repository\Interfaces\ImageRepositoryInterface;
use HiEvents\Repository\Interfaces\InvoiceRepositoryInterface;
use HiEvents\Repository\Interfaces\LifecycleEmailTemplateRepositoryInterface;
use HiEvents\Repository\Interfaces\LocationRepositoryInterface;
use HiEvents\Repository\Interfaces\MessageRepositoryInterface;
use HiEvents\Repository\Interfaces\OauthClientRepositoryInterface;
use HiEvents\Repository\Interfaces\OauthConnectionRepositoryInterface;
use HiEvents\Repository\Interfaces\OauthRefreshTokenRepositoryInterface;
use HiEvents\Repository\Interfaces\OrderApplicationFeeRepositoryInterface;
use HiEvents\Repository\Interfaces\OrderAuditLogRepositoryInterface;
use HiEvents\Repository\Interfaces\OrderItemRepositoryInterface;
use HiEvents\Repository\Interfaces\OrderPaymentPlatformFeeRepositoryInterface;
use HiEvents\Repository\Interfaces\OrderRefundRepositoryInterface;
use HiEvents\Repository\Interfaces\OrderRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerConfigurationRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerSettingsRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerSpamCheckRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerStripePlatformRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerVatSettingRepositoryInterface;
use HiEvents\Repository\Interfaces\OutgoingMessageRepositoryInterface;
use HiEvents\Repository\Interfaces\PasswordResetRepositoryInterface;
use HiEvents\Repository\Interfaces\PasswordResetTokenRepositoryInterface;
use HiEvents\Repository\Interfaces\PersonalAccessTokenRepositoryInterface;
use HiEvents\Repository\Interfaces\ProductCategoryRepositoryInterface;
use HiEvents\Repository\Interfaces\ProductOccurrenceVisibilityRepositoryInterface;
use HiEvents\Repository\Interfaces\ProductPriceOccurrenceOverrideRepositoryInterface;
use HiEvents\Repository\Interfaces\ProductPriceRepositoryInterface;
use HiEvents\Repository\Interfaces\ProductRepositoryInterface;
use HiEvents\Repository\Interfaces\ProfileRepositoryInterface;
use HiEvents\Repository\Interfaces\PromoCodeRepositoryInterface;
use HiEvents\Repository\Interfaces\QuestionAndAnswerViewRepositoryInterface;
use HiEvents\Repository\Interfaces\QuestionAnswerRepositoryInterface;
use HiEvents\Repository\Interfaces\QuestionRepositoryInterface;
use HiEvents\Repository\Interfaces\SelfServiceVerificationRepositoryInterface;
use HiEvents\Repository\Interfaces\StripeCustomerRepositoryInterface;
use HiEvents\Repository\Interfaces\StripePaymentsRepositoryInterface;
use HiEvents\Repository\Interfaces\StripePayoutsRepositoryInterface;
use HiEvents\Repository\Interfaces\SuspiciousActivityRepositoryInterface;
use HiEvents\Repository\Interfaces\TaxAndFeeRepositoryInterface;
use HiEvents\Repository\Interfaces\TicketLookupTokenRepositoryInterface;
use HiEvents\Repository\Interfaces\TicketResaleListingRepositoryInterface;
use HiEvents\Repository\Interfaces\TicketTransferRepositoryInterface;
use HiEvents\Repository\Interfaces\UserIdentityRepositoryInterface;
use HiEvents\Repository\Interfaces\UserRepositoryInterface;
use HiEvents\Repository\Interfaces\UserTrustedDeviceRepositoryInterface;
use HiEvents\Repository\Interfaces\WaitlistEntryRepositoryInterface;
use HiEvents\Repository\Interfaces\WebhookLogRepositoryInterface;
use HiEvents\Repository\Interfaces\WebhookRepositoryInterface;
use HiEvents\Repository\Interfaces\WidgetRepositoryInterface;
use Illuminate\Support\ServiceProvider;

class RepositoryServiceProvider extends ServiceProvider
{
    /**
     * @todo - find a way to auto-bind these
     */
    private static array $interfaceToConcreteMap = [
        UserRepositoryInterface::class => UserRepository::class,
        UserTrustedDeviceRepositoryInterface::class => UserTrustedDeviceRepository::class,
        AccountRepositoryInterface::class => AccountRepository::class,
        FeatureFlagRepositoryInterface::class => FeatureFlagRepository::class,
        AccountFeatureFlagOverrideRepositoryInterface::class => AccountFeatureFlagOverrideRepository::class,
        LifecycleEmailTemplateRepositoryInterface::class => LifecycleEmailTemplateRepository::class,
        AccountLifecycleNudgeRepositoryInterface::class => AccountLifecycleNudgeRepository::class,
        AccountAttributionRepositoryInterface::class => AccountAttributionRepository::class,
        AccountDeletionRequestRepositoryInterface::class => AccountDeletionRequestRepository::class,
        EventRepositoryInterface::class => EventRepository::class,
        ProductRepositoryInterface::class => ProductRepository::class,
        OrderRepositoryInterface::class => OrderRepository::class,
        AttendeeRepositoryInterface::class => AttendeeRepository::class,
        AffiliateRepositoryInterface::class => AffiliateRepository::class,
        ProfileRepositoryInterface::class => ProfileRepository::class,
        EventLineupEntryRepositoryInterface::class => EventLineupEntryRepository::class,
        EventSpaceRepositoryInterface::class => EventSpaceRepository::class,
        EventScheduleItemRepositoryInterface::class => EventScheduleItemRepository::class,
        EventScheduleItemPerformerRepositoryInterface::class => EventScheduleItemPerformerRepository::class,
        OrderItemRepositoryInterface::class => OrderItemRepository::class,
        QuestionRepositoryInterface::class => QuestionRepository::class,
        QuestionAnswerRepositoryInterface::class => QuestionAnswerRepository::class,
        StripePaymentsRepositoryInterface::class => StripePaymentsRepository::class,
        PromoCodeRepositoryInterface::class => PromoCodeRepository::class,
        MessageRepositoryInterface::class => MessageRepository::class,
        PasswordResetTokenRepositoryInterface::class => PasswordResetTokenRepository::class,
        PersonalAccessTokenRepositoryInterface::class => PersonalAccessTokenRepository::class,
        PasswordResetRepositoryInterface::class => PasswordResetRepository::class,
        TaxAndFeeRepositoryInterface::class => TaxAndFeeRepository::class,
        ImageRepositoryInterface::class => ImageRepository::class,
        ProductPriceRepositoryInterface::class => ProductPriceRepository::class,
        EventStatisticRepositoryInterface::class => EventStatisticRepository::class,
        EventSpamCheckRepositoryInterface::class => EventSpamCheckRepository::class,
        OrganizerSpamCheckRepositoryInterface::class => OrganizerSpamCheckRepository::class,
        EventDailyStatisticRepositoryInterface::class => EventDailyStatisticRepository::class,
        EventSettingsRepositoryInterface::class => EventSettingsRepository::class,
        OrganizerRepositoryInterface::class => OrganizerRepository::class,
        AccountUserRepositoryInterface::class => AccountUserRepository::class,
        AccountUserAccessGrantRepositoryInterface::class => AccountUserAccessGrantRepository::class,
        AccountUserPermissionRepositoryInterface::class => AccountUserPermissionRepository::class,
        CapacityAssignmentRepositoryInterface::class => CapacityAssignmentRepository::class,
        StripeCustomerRepositoryInterface::class => StripeCustomerRepository::class,
        CheckInListRepositoryInterface::class => CheckInListRepository::class,
        BoxOfficeRepositoryInterface::class => BoxOfficeRepository::class,
        CrmOrganizerStateRepositoryInterface::class => CrmOrganizerStateRepository::class,
        CrmAutomationRepositoryInterface::class => CrmAutomationRepository::class,
        CrmImportRepositoryInterface::class => CrmImportRepository::class,
        CrmCampaignRepositoryInterface::class => CrmCampaignRepository::class,
        CrmInsightsRepositoryInterface::class => CrmInsightsRepository::class,
        CrmContactRepositoryInterface::class => CrmContactRepository::class,
        CrmTagRepositoryInterface::class => CrmTagRepository::class,
        CrmSmsConnectionRepositoryInterface::class => CrmSmsConnectionRepository::class,
        CrmContactNoteRepositoryInterface::class => CrmContactNoteRepository::class,
        CrmContactActivityRepositoryInterface::class => CrmContactActivityRepository::class,
        CrmSegmentRepositoryInterface::class => CrmSegmentRepository::class,
        CrmBulkOperationRepositoryInterface::class => CrmBulkOperationRepository::class,
        CrmSignupFormRepositoryInterface::class => CrmSignupFormRepository::class,
        CrmSuppressionRepositoryInterface::class => CrmSuppressionRepository::class,
        CrmCampaignTemplateRepositoryInterface::class => CrmCampaignTemplateRepository::class,
        CrmPendingSubscriptionRepositoryInterface::class => CrmPendingSubscriptionRepository::class,
        CrmProjectionRepositoryInterface::class => CrmProjectionRepository::class,
        StripeTerminalReaderRepositoryInterface::class => StripeTerminalReaderRepository::class,
        AttendeeCheckInRepositoryInterface::class => AttendeeCheckInRepository::class,
        ProductCategoryRepositoryInterface::class => ProductCategoryRepository::class,
        InvoiceRepositoryInterface::class => InvoiceRepository::class,
        OrderRefundRepositoryInterface::class => OrderRefundRepository::class,
        WebhookRepositoryInterface::class => WebhookRepository::class,
        WebhookLogRepositoryInterface::class => WebhookLogRepository::class,
        OrderApplicationFeeRepositoryInterface::class => OrderApplicationFeeRepository::class,
        OrderAuditLogRepositoryInterface::class => OrderAuditLogRepository::class,
        OrderPaymentPlatformFeeRepositoryInterface::class => OrderPaymentPlatformFeeRepository::class,
        StripePayoutsRepositoryInterface::class => StripePayoutsRepository::class,
        AccountConfigurationRepositoryInterface::class => AccountConfigurationRepository::class,
        QuestionAndAnswerViewRepositoryInterface::class => QuestionAndAnswerViewRepository::class,
        OutgoingMessageRepositoryInterface::class => OutgoingMessageRepository::class,
        EmailDeliveryRepositoryInterface::class => EmailDeliveryRepository::class,
        SuspiciousActivityRepositoryInterface::class => SuspiciousActivityRepository::class,
        OrganizerSettingsRepositoryInterface::class => OrganizerSettingsRepository::class,
        EmailTemplateRepositoryInterface::class => EmailTemplateRepository::class,
        OrganizerStripePlatformRepositoryInterface::class => OrganizerStripePlatformRepository::class,
        OrganizerVatSettingRepositoryInterface::class => OrganizerVatSettingRepository::class,
        OrganizerConfigurationRepositoryInterface::class => OrganizerConfigurationRepository::class,
        TicketLookupTokenRepositoryInterface::class => TicketLookupTokenRepository::class,
        SelfServiceVerificationRepositoryInterface::class => SelfServiceVerificationRepository::class,
        TicketTransferRepositoryInterface::class => TicketTransferRepository::class,
        TicketResaleListingRepositoryInterface::class => TicketResaleListingRepository::class,
        AccountMessagingTierRepositoryInterface::class => AccountMessagingTierRepository::class,
        AccountSubscriptionRepositoryInterface::class => AccountSubscriptionRepository::class,
        AnnouncementRepositoryInterface::class => AnnouncementRepository::class,
        AnnouncementUserRepositoryInterface::class => AnnouncementUserRepository::class,
        FeatureTipDismissalRepositoryInterface::class => FeatureTipDismissalRepository::class,
        WaitlistEntryRepositoryInterface::class => WaitlistEntryRepository::class,
        WidgetRepositoryInterface::class => WidgetRepository::class,
        UserIdentityRepositoryInterface::class => UserIdentityRepository::class,
        OauthRefreshTokenRepositoryInterface::class => OauthRefreshTokenRepository::class,
        OauthConnectionRepositoryInterface::class => OauthConnectionRepository::class,
        OauthClientRepositoryInterface::class => OauthClientRepository::class,
        AccountSsoConnectionRepositoryInterface::class => AccountSsoConnectionRepository::class,
        AccountSsoDomainRepositoryInterface::class => AccountSsoDomainRepository::class,
        EventOccurrenceRepositoryInterface::class => EventOccurrenceRepository::class,
        EventOccurrenceStatisticRepositoryInterface::class => EventOccurrenceStatisticRepository::class,
        EventOccurrenceDailyStatisticRepositoryInterface::class => EventOccurrenceDailyStatisticRepository::class,
        ProductOccurrenceVisibilityRepositoryInterface::class => ProductOccurrenceVisibilityRepository::class,
        ProductPriceOccurrenceOverrideRepositoryInterface::class => ProductPriceOccurrenceOverrideRepository::class,
        LocationRepositoryInterface::class => LocationRepository::class,
        SeatMapRepositoryInterface::class => SeatMapRepository::class,
        SeatClaimRepositoryInterface::class => SeatClaimRepository::class,
        EventSeatMapRepositoryInterface::class => EventSeatMapRepository::class,
        EventSeatMapBandProductRepositoryInterface::class => EventSeatMapBandProductRepository::class,
        EventLocationRepositoryInterface::class => EventLocationRepository::class,
    ];

    public function register(): void
    {
        foreach (self::$interfaceToConcreteMap as $interface => $concrete) {
            $this->app->bind($interface, $concrete);
        }
    }
}
