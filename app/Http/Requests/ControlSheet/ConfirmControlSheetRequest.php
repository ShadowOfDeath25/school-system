<?php

namespace App\Http\Requests\ControlSheet;

use Illuminate\Foundation\Http\FormRequest;

class ConfirmControlSheetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'import_token' => ['required', 'string', 'uuid'],
            'allow_blanks' => ['boolean'],
            'conflict_resolutions' => ['nullable', 'array'],
            'conflict_resolutions.*' => ['required', 'string', 'in:system,sheet'],
        ];
    }
}
