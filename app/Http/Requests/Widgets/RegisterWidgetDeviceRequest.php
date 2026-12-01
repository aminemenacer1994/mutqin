<?php

namespace App\Http\Requests\Widgets;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterWidgetDeviceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'device_uuid' => ['required', 'uuid'],
            'platform' => ['required', 'string', Rule::in(config('widgets.platforms', []))],
            'label' => ['sometimes', 'nullable', 'string', 'max:120'],
        ];
    }
}