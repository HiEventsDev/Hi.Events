<?php

namespace HiEvents\Services\Domain\Report\OrganizerReports;

use HiEvents\DomainObjects\Status\OrderRefundStatus;
use HiEvents\DomainObjects\Status\OrderStatus;
use HiEvents\Helper\Currency;
use HiEvents\Repository\Interfaces\OrganizerRepositoryInterface;
use HiEvents\Services\Domain\Report\Concerns\BindsReportFilters;
use HiEvents\Services\Domain\Report\DTO\PaginatedReportDTO;
use Illuminate\Cache\Repository;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Carbon;

class PlatformFeesReport
{
    use BindsReportFilters;

    private const CACHE_TTL_SECONDS = 30;

    public function __construct(
        private readonly Repository $cache,
        private readonly DatabaseManager $queryBuilder,
        private readonly OrganizerRepositoryInterface $organizerRepository,
    ) {}

    public function generateReport(
        int $organizerId,
        ?string $currency = null,
        ?Carbon $startDate = null,
        ?Carbon $endDate = null,
        ?int $eventId = null,
        int $page = 1,
        int $perPage = 1000,
    ): PaginatedReportDTO {
        $organizer = $this->organizerRepository->findById($organizerId);
        $timezone = $organizer->getTimezone();

        $endDate = $endDate
            ? $endDate->copy()->setTimezone($timezone)->endOfDay()
            : now($timezone)->endOfDay();
        $startDate = $startDate
            ? $startDate->copy()->setTimezone($timezone)->startOfDay()
            : $endDate->copy()->subDays(30)->startOfDay();

        $cacheKey = $this->getCacheKeyWithEvent($organizerId, $currency, $startDate, $endDate, $eventId, $page, $perPage);

        $total = $this->cache->remember(
            key: $cacheKey.'.count',
            ttl: Carbon::now()->addSeconds(self::CACHE_TTL_SECONDS),
            callback: fn (): int => $this->getCount($organizerId, $startDate, $endDate, $currency, $eventId)
        );

        $results = $this->cache->remember(
            key: $cacheKey,
            ttl: Carbon::now()->addSeconds(self::CACHE_TTL_SECONDS),
            callback: fn () => $this->queryBuilder->select(
                $this->buildSqlQuery($currency, $eventId, $page, $perPage),
                $this->bindings($organizerId, $startDate, $endDate, $currency),
            )
        );

        $data = collect($results)->map(function ($row) {
            $currencyCode = strtoupper($row->currency ?? 'USD');
            $divisor = Currency::isZeroDecimalCurrency($currencyCode) ? 1 : 100;
            $gross = $row->application_fee_gross ?? 0;
            $net = $row->application_fee_net ?? $gross;

            return (object) [
                'event_name' => $row->event_name,
                'event_id' => $row->event_id,
                'payment_date' => $row->payment_date,
                'order_reference' => $row->order_reference,
                'order_id' => $row->order_id,
                'amount_paid' => Currency::round(($row->amount_received ?? 0) / $divisor),
                'fee_amount' => Currency::round($net / $divisor),
                'vat_rate' => $row->application_fee_vat_rate,
                'vat_amount' => Currency::round(($row->application_fee_vat ?? 0) / $divisor),
                'total_fee' => Currency::round($gross / $divisor),
                'currency' => $currencyCode,
                'payment_intent_id' => $row->payment_intent_id,
                'stripe_account_id' => $row->connected_account_id,
            ];
        });

        return new PaginatedReportDTO(
            data: $data,
            total: $total,
            page: $page,
            perPage: $perPage,
            lastPage: (int) ceil($total / $perPage),
        );
    }

    private function getCount(int $organizerId, Carbon $startDate, Carbon $endDate, ?string $currency, ?int $eventId): int
    {
        $result = $this->queryBuilder->select(
            $this->buildCountQuery($currency, $eventId),
            $this->bindings($organizerId, $startDate, $endDate, $currency),
        );

        return (int) ($result[0]->count ?? 0);
    }

    private function bindings(int $organizerId, Carbon $startDate, Carbon $endDate, ?string $currency): array
    {
        return [
            'organizer_id' => $organizerId,
            ...$this->utcRangeBindings($startDate, $endDate),
            ...$this->currencyBinding($currency),
        ];
    }

    private function buildCountQuery(?string $currency, ?int $eventId): string
    {
        $completedStatus = OrderStatus::COMPLETED->name;
        $refundedStatus = OrderRefundStatus::REFUNDED->name;
        $currencyFilter = $this->buildCurrencyFilter('sp.currency', $currency);
        $eventFilter = $this->buildEventFilter($eventId);

        return <<<SQL
            SELECT COUNT(*) as count
            FROM stripe_payments sp
            INNER JOIN orders o ON sp.order_id = o.id
            INNER JOIN events e ON o.event_id = e.id
            WHERE e.organizer_id = :organizer_id
                AND e.deleted_at IS NULL
                AND o.deleted_at IS NULL
                AND sp.deleted_at IS NULL
                AND o.status = '$completedStatus'
                AND (o.refund_status IS NULL OR o.refund_status != '$refundedStatus')
                AND sp.amount_received IS NOT NULL
                AND sp.application_fee_gross > 0
                AND sp.created_at >= :start_at
                AND sp.created_at <= :end_at
                $currencyFilter
                $eventFilter
SQL;
    }

    private function buildSqlQuery(?string $currency, ?int $eventId, int $page = 1, int $perPage = 1000): string
    {
        $completedStatus = OrderStatus::COMPLETED->name;
        $refundedStatus = OrderRefundStatus::REFUNDED->name;
        $currencyFilter = $this->buildCurrencyFilter('sp.currency', $currency);
        $eventFilter = $this->buildEventFilter($eventId);
        $offset = ($page - 1) * $perPage;

        return <<<SQL
            SELECT
                e.title AS event_name,
                e.id AS event_id,
                sp.created_at AS payment_date,
                o.short_id AS order_reference,
                o.id AS order_id,
                sp.amount_received,
                sp.application_fee_net,
                sp.application_fee_vat_rate,
                sp.application_fee_vat,
                sp.application_fee_gross,
                sp.currency,
                sp.payment_intent_id,
                sp.connected_account_id
            FROM stripe_payments sp
            INNER JOIN orders o ON sp.order_id = o.id
            INNER JOIN events e ON o.event_id = e.id
            WHERE e.organizer_id = :organizer_id
                AND e.deleted_at IS NULL
                AND o.deleted_at IS NULL
                AND sp.deleted_at IS NULL
                AND o.status = '$completedStatus'
                AND (o.refund_status IS NULL OR o.refund_status != '$refundedStatus')
                AND sp.amount_received IS NOT NULL
                AND sp.application_fee_gross > 0
                AND sp.created_at >= :start_at
                AND sp.created_at <= :end_at
                $currencyFilter
                $eventFilter
            ORDER BY sp.created_at DESC
            LIMIT $perPage OFFSET $offset
SQL;
    }

    private function buildEventFilter(?int $eventId): string
    {
        if ($eventId === null) {
            return '';
        }

        return "AND e.id = $eventId";
    }

    private function getCacheKeyWithEvent(int $organizerId, ?string $currency, ?Carbon $startDate, ?Carbon $endDate, ?int $eventId, int $page, int $perPage): string
    {
        return static::class."$organizerId.$currency.{$startDate?->toDateString()}.{$endDate?->toDateString()}.$eventId.$page.$perPage";
    }
}
