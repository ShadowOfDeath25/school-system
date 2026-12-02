<?php

namespace App\Http\Requests\Roles;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRoleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [Rule::unique('roles', 'name')->ignore($this->route('role')), 'string'],
            'permissions' => ['array'],
            'permissions.*' => ['required', 'string', 'exists:permissions,name'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'اسم الرتبة',
        ];
    }
}
