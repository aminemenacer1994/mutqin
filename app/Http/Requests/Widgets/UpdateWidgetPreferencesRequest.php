<?php

namespace App\Http\Requests\Widgets;

use App\Enums\PlatformContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWidgetPreferencesRequest extends FormRequest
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
        $roles = array_map(fn (PlatformContext $c) => $c->value, PlatformContext::cases());

        return [
            'offline_cache_enabled' => ['sometimes', 'boolean'],
            'show_stale_indicators' => ['sometimes', 'boolean'],
            'show_student_names_on_teacher_device' => ['sometimes', 'boolean'],
            'preferred_learning_group_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'active_role' => ['sometimes', 'nullable', 'string', Rule::in($roles)],
        ];
    }
}