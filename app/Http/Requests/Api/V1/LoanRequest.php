<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Loan;
use Illuminate\Foundation\Http\FormRequest;

class LoanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Loan::class);
    }

    public function rules(): array
    {
        return [
            'book_id' => ['required', 'integer', 'exists:books,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'book_id.required' => 'El libro es obligatorio.',
            'book_id.integer' => 'El libro debe ser un número.',
            'book_id.exists' => 'El libro no existe.',
        ];
    }
}