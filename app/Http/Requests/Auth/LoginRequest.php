<?php

namespace App\Http\Requests\Auth;

use App\Enums\LoginPortal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class LoginRequest extends FormRequest
{
    /**
     * Determine whether the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge([
                'email' => Str::lower(trim($this->input('email'))),
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'portal' => ['required', Rule::enum(LoginPortal::class)],
        ];
    }

    /**
     * Get the login page the request came from.
     */
    public function portal(): LoginPortal
    {
        return $this->enum('portal', LoginPortal::class);
    }

    /**
     * Get the credentials used by Laravel's session guard.
     *
     * @return array{email: string, password: string}
     */
    public function credentials(): array
    {
        return [
            'email' => $this->string('email')->toString(),
            'password' => (string) $this->input('password'),
        ];
    }
}
