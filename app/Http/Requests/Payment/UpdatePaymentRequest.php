<?php

namespace App\Http\Requests\Payment;

use App\Models\Payment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdatePaymentRequest extends FormRequest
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
            'academic_year' => ['exists:academic_years,name'],
            'level' => ['string'],
            'type' => ['string'],
            'student_id' => ['numeric', 'exists:students,id'],
            'date' => ['date'],
            'value' => ['numeric'],
        ];
    }

    public function attributes(): array
    {
        return [
            'type' => 'نوع الدفع',
            'value' => 'المبلغ المدفوع',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $routePayment = $this->route('payment');
            $payment = $routePayment instanceof Payment
                ? $routePayment
                : ($routePayment ? Payment::find($routePayment) : null);

            if (! $payment || ! $payment->installment_payment_batch_id) {
                return;
            }

            if ($this->filled('student_id') && (int) $this->input('student_id') !== (int) $payment->student_id) {
                $validator->errors()->add('student_id', 'لا يمكن نقل دفعة مرتبطة بإيصال تقسيط إلى طالب آخر');
            }

            if ($this->filled('academic_year') && (string) $this->input('academic_year') !== (string) $payment->academic_year) {
                $validator->errors()->add('academic_year', 'لا يمكن تغيير العام الدراسي لدفعة مرتبطة بإيصال تقسيط');
            }
        });
    }
}
