<?php

declare(strict_types=1);

namespace HiEvents\Models;

class EventCategory extends BaseModel
{
    protected function getFillableFields(): array
    {
        return ['key', 'name', 'emoji', 'terminology', 'sort_order', 'is_active'];
    }

    protected function getCastMap(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
