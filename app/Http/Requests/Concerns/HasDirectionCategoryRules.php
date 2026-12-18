<?php

namespace App\Http\Requests\Concerns;

trait HasDirectionCategoryRules
{
    /**
     * Build validation rules for direction_category_id based on act type
     * (single select for Act Type 2, multi-select otherwise).
     */
    protected function directionCategoryRules(): array
    {
        if ((string) $this->input('direction_act_type_id') === '2') {
            return [
                'direction_category_id' => 'required|integer|exists:direction_categories,id',
            ];
        }

        return [
            'direction_category_id' => 'required|array|min:1',
            'direction_category_id.*' => 'required|integer|exists:direction_categories,id',
        ];
    }

    /**
     * Validation error messages for direction_category_id.
     */
    protected function directionCategoryMessages(): array
    {
        return [
            'direction_category_id.required' => 'Please select the Direction Category.',
            'direction_category_id.array' => 'Please select a valid Direction Category.',
            'direction_category_id.min' => 'Please select at least one Direction Category.',
            'direction_category_id.integer' => 'Please select a valid Direction Category.',
            'direction_category_id.exists' => 'Please select a valid Direction Category.',
            'direction_category_id.*.required' => 'Please select a Direction Category.',
            'direction_category_id.*.integer' => 'Please select a valid Direction Category.',
            'direction_category_id.*.exists' => 'One or more selected Direction Categories are invalid.',
        ];
    }
}
