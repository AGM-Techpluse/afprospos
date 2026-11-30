<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateQcFailPolicyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', 'in:diagnosis,cancel'],
            'repair_duration_days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ];
    }
}
