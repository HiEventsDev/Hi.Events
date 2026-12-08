<?php

declare(strict_types=1);

namespace HiEvents\Services\Application\Handlers\EventCategory\DTO;

use HiEvents\DataTransferObjects\BaseDataObject;

class UpsertEventCategoryDTO extends BaseDataObject
{
    public function __construct(
        public readonly string $name,
        public readonly string $terminology,
        public readonly bool $isActive,
        public readonly ?string $key = null,
        public readonly ?string $emoji = null,
        public readonly ?int $sortOrder = null,
        public readonly ?int $eventCategoryId = null,
    ) {}
}
