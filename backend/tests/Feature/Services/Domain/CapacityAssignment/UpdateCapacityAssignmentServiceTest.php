<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Domain\CapacityAssignment;

use HiEvents\DomainObjects\CapacityAssignmentDomainObject;
use HiEvents\DomainObjects\Enums\CapacityAssignmentAppliesTo;
use HiEvents\DomainObjects\Enums\EventType;
use HiEvents\DomainObjects\Status\CapacityAssignmentStatus;
use HiEvents\Services\Domain\CapacityAssignment\UpdateCapacityAssignmentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Support\InsertsRecurringEventRows;
use Tests\TestCase;

class UpdateCapacityAssignmentServiceTest extends TestCase
{
    use DatabaseTransactions;
    use InsertsRecurringEventRows;

    private UpdateCapacityAssignmentService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = $this->app->make(UpdateCapacityAssignmentService::class);
        $this->insertAccountAndOrganizer();
        $this->eventId = $this->insertEvent(EventType::SINGLE->name);
    }

    public function test_adding_a_product_with_existing_sales_counts_them_towards_used_capacity(): void
    {
        $regular = $this->insertProductWithSales(209);
        $reduced = $this->insertProductWithSales(21);
        $raffle = $this->insertProductWithSales(6);
        $assignmentId = $this->insertCapacityAssignment([$regular, $reduced], usedCapacity: 230);

        $this->update($assignmentId, [$regular, $reduced, $raffle]);

        $this->assertSame(236, $this->usedCapacity($assignmentId));
    }

    public function test_removing_a_product_stops_counting_its_sales(): void
    {
        $regular = $this->insertProductWithSales(209);
        $reduced = $this->insertProductWithSales(21);
        $assignmentId = $this->insertCapacityAssignment([$regular, $reduced], usedCapacity: 230);

        $this->update($assignmentId, [$regular]);

        $this->assertSame(209, $this->usedCapacity($assignmentId));
    }

    public function test_sales_across_every_price_of_a_tiered_product_are_counted(): void
    {
        $regular = $this->insertProductWithSales(10);
        $tiered = $this->insertProduct();
        $this->insertPrice($tiered, initialQuantity: 50, quantitySold: 4);
        $this->insertPrice($tiered, initialQuantity: 50, quantitySold: 3);
        $assignmentId = $this->insertCapacityAssignment([$regular], usedCapacity: 10);

        $this->update($assignmentId, [$regular, $tiered]);

        $this->assertSame(17, $this->usedCapacity($assignmentId));
    }

    public function test_used_capacity_is_kept_when_no_product_ids_are_given(): void
    {
        $regular = $this->insertProductWithSales(209);
        $assignmentId = $this->insertCapacityAssignment([$regular], usedCapacity: 209);

        $this->update($assignmentId, null);

        $this->assertSame(209, $this->usedCapacity($assignmentId));
    }

    private function update(int $assignmentId, ?array $productIds): void
    {
        $this->service->updateCapacityAssignment(
            (new CapacityAssignmentDomainObject)
                ->setId($assignmentId)
                ->setName('Shared pool')
                ->setEventId($this->eventId)
                ->setCapacity(300)
                ->setAppliesTo(CapacityAssignmentAppliesTo::PRODUCTS->name)
                ->setStatus(CapacityAssignmentStatus::ACTIVE->name),
            $productIds,
        );
    }

    private function insertProductWithSales(int $quantitySold): int
    {
        $productId = $this->insertProduct();
        $this->insertPrice($productId, initialQuantity: 500, quantitySold: $quantitySold);

        return $productId;
    }

    private function insertCapacityAssignment(array $productIds, int $usedCapacity): int
    {
        $assignmentId = DB::table('capacity_assignments')->insertGetId([
            'event_id' => $this->eventId,
            'name' => 'Shared pool',
            'capacity' => 300,
            'used_capacity' => $usedCapacity,
            'applies_to' => CapacityAssignmentAppliesTo::PRODUCTS->name,
            'status' => CapacityAssignmentStatus::ACTIVE->name,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($productIds as $productId) {
            DB::table('product_capacity_assignments')->insert([
                'product_id' => $productId,
                'capacity_assignment_id' => $assignmentId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $assignmentId;
    }

    private function usedCapacity(int $assignmentId): int
    {
        return (int) DB::table('capacity_assignments')->where('id', $assignmentId)->value('used_capacity');
    }
}
