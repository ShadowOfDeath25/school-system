<?php

namespace App\Http\Requests\Student;

use App\Rules\AgeForGrade;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $studentId = $this->route('student')->id;

        return [
            'name_in_arabic' => ['sometimes', 'string'],
            'name_in_english' => ['sometimes', 'string'],
            'nid' => ['sometimes', 'string', 'regex:/^([0-9]{14}|SEED[0-9]{8})$/', Rule::unique('students')->ignore($studentId)],
            'birth_date' => ['sometimes', 'date', new AgeForGrade],
            'birth_address' => ['sometimes', 'string'],
            'language' => ['string', 'in:عربي,لغات'],
            'gender' => ['sometimes', 'string', Rule::in(['female', 'male'])],
            'religion' => ['sometimes', 'string', Rule::in(['مسيحي', 'مسلم'])],
            'nationality' => ['sometimes', 'string'],
            'note' => ['sometimes', 'string', 'nullable', Rule::exists('note_types', 'name')],
            'status' => ['sometimes', 'string', Rule::in(['مستجد', 'باقي', 'تم سحب ملفه'])],
            'reg_number' => ['sometimes', 'string', 'numeric'],
            'withdrawn' => ['sometimes', 'boolean'],
            'classroom_id' => ['nullable', 'sometimes', 'numeric', 'exists:classrooms,id'],
            'grade' => ['numeric', 'min:1', 'max:11'],
            'level' => ['string', 'in:ابتدائي,اعدادي,رياض أطفال'],
            'parents' => ['sometimes', 'array'],
            'parents.*.name' => ['required', 'string', 'max:255'],
            'parents.*.phone_number' => ['nullable', 'string', 'max:20', 'distinct'],
            'parents.*.job' => ['nullable', 'string', 'max:255'],
            'parents.*.edu' => ['nullable', 'string', 'max:255'],
            'parents.*.gender' => ['required', 'string', Rule::in(['female', 'male'])],
            'parents.*.nid' => ['nullable', 'string', 'regex:/^[0-9]{14}$/'],
            'father_nid' => ['nullable', 'string', 'regex:/^[0-9]{14}$/'],
            'mother_nid' => ['nullable', 'string', 'regex:/^[0-9]{14}$/'],
            'guardian_type' => ['sometimes', 'string', Rule::in(['father', 'mother', 'other'])],
            'guardian_relationship' => ['required_if:guardian_type,other', 'nullable', 'string', 'max:255'],
            'guardian_name' => ['required_if:guardian_type,other', 'nullable', 'string', 'max:255'],
            'guardian_nid' => ['nullable', 'string', 'regex:/^[0-9]{14}$/'],
            'guardian_phone_number' => ['nullable', 'string', 'regex:/^(?:\+20|0)?1[0125][0-9]{8}$/'],
            'guardian_job' => ['nullable', 'string', 'max:255'],
            'guardian_edu' => ['nullable', 'string', 'max:255'],
            'photo' => ['nullable', 'sometimes', 'image', 'max:2048'],
        ];
    }

    public function attributes(): array
    {
        return [
            'note' => 'العلامة المميزة',
        ];
    }
}
