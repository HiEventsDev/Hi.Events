<?php

declare(strict_types=1);

namespace HiEvents\Http\Request\EventCategory;

use HiEvents\DomainObjects\Enums\ProductTerminology;
use HiEvents\Http\Request\BaseRequest;
use Illuminate\Validation\Rule;

class UpsertEventCategoryRequest extends BaseRequest
{
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'min:1', 'max:100'],
            'emoji' => ['nullable', 'string', 'max:16'],
            'terminology' => ['required', Rule::in(array_column(ProductTerminology::cases(), 'name'))],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'is_active' => ['required', 'boolean'],
        ];

        if ($this->isMethod('POST')) {
            $rules['key'] = ['required', 'string', 'regex:/^[A-Z][A-Z0-9_]{1,31}$/', 'unique:event_categories,key'];
        }

        return $rules;
    }
}
