<?php

namespace HiEvents\Http\Actions\Reports;

use HiEvents\DomainObjects\Enums\OrganizerReportTypes;
use HiEvents\DomainObjects\Enums\Permission;
use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\Http\Actions\BaseAction;
use HiEvents\Http\Request\Report\GetOrganizerReportRequest;
use HiEvents\Services\Application\Handlers\Reports\DTO\GetOrganizerReportDTO;
use HiEvents\Services\Application\Handlers\Reports\GetOrganizerReportHandler;
use HiEvents\Services\Domain\Auth\AuthUserService;
use HiEvents\Services\Domain\Report\DTO\PaginatedReportDTO;
use HiEvents\Services\Infrastructure\Export\SpreadsheetFormulaEscaper;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class ExportOrganizerReportAction extends BaseAction
{
    private const MAX_EXPORT_ROWS = 15000;

    private const API_LOCALE = 'en';

    private const API_APP_NAME = 'Hi.Events';

    public function __construct(
        private readonly GetOrganizerReportHandler $reportHandler,
        private readonly SpreadsheetFormulaEscaper $formulaEscaper,
        private readonly AuthUserService $authUserService,
    ) {}

    /**
     * @throws ValidationException
     */
    public function __invoke(GetOrganizerReportRequest $request, int $organizerId, string $reportType): StreamedResponse
    {
        $this->isActionAuthorized($organizerId, OrganizerDomainObject::class);

        $this->validateDateRange($request);

        if (! in_array($reportType, OrganizerReportTypes::valuesArray(), true)) {
            throw new BadRequestHttpException(__('Invalid report type.'));
        }

        if (OrganizerReportTypes::from($reportType)->isFinancial()) {
            $this->requirePermission(Permission::VIEW_FINANCIALS);
        }

        $reportData = $this->reportHandler->handle(
            reportData: new GetOrganizerReportDTO(
                organizerId: $organizerId,
                reportType: OrganizerReportTypes::from($reportType),
                startDate: $request->validated('start_date'),
                endDate: $request->validated('end_date'),
                currency: $request->validated('currency'),
                eventId: $request->validated('event_id'),
                page: 1,
                perPage: self::MAX_EXPORT_ROWS,
            ),
        );

        $data = $reportData instanceof PaginatedReportDTO
            ? $reportData->data
            : $reportData;

        if ($this->authUserService->isApiKeyRequest()) {
            App::setLocale(self::API_LOCALE);
        }

        $filename = $this->getFileBaseName($reportType).'_'.date('Y-m-d_H-i-s').'.csv';

        return new StreamedResponse(function () use ($data, $reportType): void {
            $handle = fopen('php://output', 'w');

            $headers = $this->getHeadersForReportType($reportType);
            fputcsv($handle, $headers);

            foreach ($data as $row) {
                $csvRow = $this->formatRowForReportType($row, $reportType);
                fputcsv($handle, $this->formulaEscaper->escapeRow($csvRow));
            }

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    private function getFileBaseName(string $reportType): string
    {
        return match ($reportType) {
            OrganizerReportTypes::PLATFORM_FEES->value => __('platform_fees'),
            OrganizerReportTypes::REVENUE_SUMMARY->value => __('revenue_summary'),
            OrganizerReportTypes::EVENTS_PERFORMANCE->value => __('events_performance'),
            OrganizerReportTypes::TAX_SUMMARY->value => __('tax_summary'),
            OrganizerReportTypes::CHECK_IN_SUMMARY->value => __('check_in_summary'),
            default => $reportType,
        };
    }

    private function getHeadersForReportType(string $reportType): array
    {
        return match ($reportType) {
            OrganizerReportTypes::PLATFORM_FEES->value => [
                __('Event'),
                __('Payment Date'),
                __('Order Reference'),
                __('Amount Paid'),
                __(':appName Fee', ['appName' => $this->authUserService->isApiKeyRequest() ? self::API_APP_NAME : config('app.name')]),
                __('VAT Rate'),
                __('VAT on Fee'),
                __('Total Fee'),
                __('Currency'),
                __('Stripe Payment ID'),
            ],
            OrganizerReportTypes::REVENUE_SUMMARY->value => [
                __('Date'),
                __('Gross Sales'),
                __('Net Revenue'),
                __('Total Refunded'),
                __('Total Tax'),
                __('Total Fee'),
                __('Order Count'),
            ],
            OrganizerReportTypes::EVENTS_PERFORMANCE->value => [
                __('Event ID'),
                __('Event Name'),
                __('Currency'),
                __('Start Date'),
                __('End Date'),
                __('Status'),
                __('Event State'),
                __('Products Sold'),
                __('Gross Revenue'),
                __('Total Refunded'),
                __('Net Revenue'),
                __('Total Tax'),
                __('Total Fee'),
                __('Total Orders'),
                __('Unique Customers'),
                __('Page Views'),
            ],
            OrganizerReportTypes::TAX_SUMMARY->value => [
                __('Event ID'),
                __('Event Name'),
                __('Currency'),
                __('Tax Name'),
                __('Tax Rate'),
                __('Total Collected'),
                __('Order Count'),
            ],
            OrganizerReportTypes::CHECK_IN_SUMMARY->value => [
                __('Event ID'),
                __('Event Name'),
                __('Start Date'),
                __('Total Attendees'),
                __('Total Checked In'),
                __('Check-in Rate (%)'),
                __('Check-in Lists Count'),
            ],
            default => [],
        };
    }

    private function formatRowForReportType(object $row, string $reportType): array
    {
        return match ($reportType) {
            OrganizerReportTypes::PLATFORM_FEES->value => [
                $row->event_name ?? '',
                $row->payment_date ? date('Y-m-d H:i:s', strtotime($row->payment_date)) : '',
                $row->order_reference ?? '',
                $row->amount_paid ?? 0,
                $row->fee_amount ?? 0,
                $row->vat_rate !== null ? ($row->vat_rate * 100).'%' : '',
                $row->vat_amount ?? 0,
                $row->total_fee ?? 0,
                $row->currency ?? '',
                $row->payment_intent_id ?? '',
            ],
            OrganizerReportTypes::REVENUE_SUMMARY->value => [
                $row->date ?? '',
                $row->gross_sales ?? 0,
                $row->net_revenue ?? 0,
                $row->total_refunded ?? 0,
                $row->total_tax ?? 0,
                $row->total_fee ?? 0,
                $row->order_count ?? 0,
            ],
            OrganizerReportTypes::EVENTS_PERFORMANCE->value => [
                $row->event_id ?? '',
                $row->event_name ?? '',
                $row->event_currency ?? '',
                $row->start_date ?? '',
                $row->end_date ?? '',
                $row->status ?? '',
                $row->event_state ?? '',
                $row->products_sold ?? 0,
                $row->gross_revenue ?? 0,
                $row->total_refunded ?? 0,
                $row->net_revenue ?? 0,
                $row->total_tax ?? 0,
                $row->total_fee ?? 0,
                $row->total_orders ?? 0,
                $row->unique_customers ?? 0,
                $row->page_views ?? 0,
            ],
            OrganizerReportTypes::TAX_SUMMARY->value => [
                $row->event_id ?? '',
                $row->event_name ?? '',
                $row->event_currency ?? '',
                $row->tax_name ?? '',
                $row->tax_rate !== null ? ((float) $row->tax_rate).'%' : '',
                $row->total_collected ?? 0,
                $row->order_count ?? 0,
            ],
            OrganizerReportTypes::CHECK_IN_SUMMARY->value => [
                $row->event_id ?? '',
                $row->event_name ?? '',
                $row->start_date ?? '',
                $row->total_attendees ?? 0,
                $row->total_checked_in ?? 0,
                $row->check_in_rate ?? 0,
                $row->check_in_lists_count ?? 0,
            ],
            default => [],
        };
    }

    /**
     * @throws ValidationException
     */
    private function validateDateRange(GetOrganizerReportRequest $request): void
    {
        $startDate = $request->validated('start_date');
        $endDate = $request->validated('end_date');

        if (! $startDate || ! $endDate) {
            return;
        }

        $diffInDays = Carbon::parse($startDate)->diffInDays(Carbon::parse($endDate));

        if ($diffInDays > 370) {
            throw ValidationException::withMessages(['start_date' => __('Date range must be less than 370 days.')]);
        }
    }
}
