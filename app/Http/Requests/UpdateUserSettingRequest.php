<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        $files = is_array($this->file('profile_image_upload'))
            ? ['profile_image_upload.*' => ['image', 'max:2048']]
            : ['profile_image_upload' => ['nullable', 'image', 'max:2048']];

        return [
            'name'  => ['required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->user()?->id)],
            ...$files,
        ];
    }
}
