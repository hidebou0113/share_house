<?php

namespace App\Http\Requests\Resident;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class CalendarRequest extends FormRequest
{
    /**
     * Residents only: the route's middleware checks the role.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'month' => ['required', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])\z/'],
        ];
    }

    /**
     * The first day of the requested month.
     */
    public function month(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $this->string('month')->toString().'-01');
    }
}
