<?php

namespace App\Http\Requests\Line;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StartLineLinkRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * The link token is opaque, so only its length and URL-safe characters are checked before it is sent back
     * to LINE in the account link URL.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'link_token' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9._~-]+$/'],
        ];
    }
}
