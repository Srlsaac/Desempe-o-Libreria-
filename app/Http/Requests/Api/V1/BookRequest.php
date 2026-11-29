<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Book;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BookRequest extends FormRequest
{
    public function authorize(): bool
    {
        $book = $this->route('book');

        return $book
            ? $this->user()->can('update', $book)
            : $this->user()->can('create', Book::class);
    }

    public function rules(): array
    {
        $book = $this->route('book');
        $presence = $book ? 'sometimes' : 'required';

        return [
            'category_id' => [$presence, 'integer', 'exists:categories,id'],
            'author_id' => [$presence, 'integer', 'exists:authors,id'],
            'title' => [$presence, 'string', 'max:255'],
            'isbn' => ['nullable', 'string', 'max:20', Rule::unique('books', 'isbn')->ignore($book?->id)],
            'description' => ['nullable', 'string'],
            'year' => ['nullable', 'integer', 'min:1000', 'max:'.(now()->year + 1)],
            'copies_total' => [$presence, 'integer', 'min:1', 'max:1000'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'category_id.required' => 'La categoría es obligatoria.',
            'category_id.exists' => 'La categoría no existe.',
            'author_id.required' => 'El autor es obligatorio.',
            'author_id.exists' => 'El autor no existe.',
            'title.required' => 'El título es obligatorio.',
            'isbn.unique' => 'Ya existe un libro con ese ISBN.',
            'year.integer' => 'El año debe ser un número.',
            'copies_total.required' => 'El total de copias es obligatorio.',
            'copies_total.min' => 'Debe haber al menos 1 copia.',
        ];
    }
}