<?php

namespace Tests\Unit\DomainObjects\Enums;

use HiEvents\DomainObjects\Enums\ProductTerminology;
use Tests\TestCase;

class ProductTerminologyTest extends TestCase
{
    public function test_from_name_resolves_every_terminology(): void
    {
        foreach (ProductTerminology::cases() as $terminology) {
            $this->assertSame($terminology, ProductTerminology::fromName($terminology->name));
        }
    }

    public function test_from_name_falls_back_to_tickets_for_null_and_unknown_values(): void
    {
        $this->assertSame(ProductTerminology::TICKETS, ProductTerminology::fromName(null));
        $this->assertSame(ProductTerminology::TICKETS, ProductTerminology::fromName('NOT_A_TERMINOLOGY'));
    }

    public function test_every_terminology_has_default_wording(): void
    {
        foreach (ProductTerminology::cases() as $terminology) {
            $this->assertNotSame('', $terminology->defaultProductCategoryName());
            $this->assertNotSame('', $terminology->defaultNoProductsMessage());
            $this->assertNotSame('', $terminology->defaultContinueButtonText());
        }
    }

    public function test_tickets_terminology_keeps_existing_defaults(): void
    {
        $this->assertSame('Tickets', ProductTerminology::TICKETS->defaultProductCategoryName());
        $this->assertSame('There are no tickets available for this event', ProductTerminology::TICKETS->defaultNoProductsMessage());
        $this->assertSame('Continue', ProductTerminology::TICKETS->defaultContinueButtonText());
        $this->assertNull(ProductTerminology::TICKETS->defaultGetTicketsButtonText());
    }

    public function test_non_ticket_terminologies_provide_get_tickets_button_text(): void
    {
        $this->assertSame('Book Now', ProductTerminology::CLASSES->defaultGetTicketsButtonText());
        $this->assertSame('Book Now', ProductTerminology::BOOKINGS->defaultGetTicketsButtonText());
        $this->assertSame('Register', ProductTerminology::REGISTRATIONS->defaultGetTicketsButtonText());
        $this->assertSame('Get Passes', ProductTerminology::PASSES->defaultGetTicketsButtonText());
    }
}
