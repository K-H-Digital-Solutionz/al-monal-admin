<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AdminPaymentFilters extends FormRequest
{
    public function rules(): array
    {
        return [
            'date_from' => 'nullable|date_format:Y-m-d',
            'date_to' => 'nullable|date_format:Y-m-d'.($this->filled('date_from') ? '|after_or_equal:date_from' : ''),
            'city_id' => 'nullable|integer|exists:cities,id',
            'rider_id' => 'nullable|integer|exists:riders,id',
            'q' => 'nullable|string|max:100',
            'method' => 'nullable|in:clear,split',
        ];
    }

    public function filters(): array
    {
        $filters = $this->validated() + [
            'date_from' => null,
            'date_to' => null,
            'city_id' => null,
            'rider_id' => null,
        ];

        if ($filters['date_from'] === null && $filters['date_to'] === null) {
            $today = today();
            $filters['date_from'] = $today->copy()->subDays(6)->toDateString();
            $filters['date_to'] = $today->toDateString();
        }

        return $filters;
    }
}
