<?php

namespace App\Http\Requests;

use App\Models\Incident;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreIncidentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Incident::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'occured_date' => [
                'required',
                'date',
                'before_or_equal:today',
            ],
            'occured_hour' => [
                'required',
                'integer',
                'min:0',
                'max:23',
            ],
            'infection' => [
                'required',
                Rule::in(['none', 'encephalitis', 'borreliosis']),
            ],
            'address' => [
                'nullable',
                'string',
                'max:255',
            ],
            'anamnesis' => [
                'nullable',
                'string',
                'max:400',
            ],
            'location' => 'required|array|size:2',
            'location.0' => 'required|numeric|between:-180,180',
            'location.1' => 'required|numeric|between:-90,90',
        ];
    }

    public function messages(): array
    {
        return [
            'occured_date.required' => 'Укажите дату укуса',
            'occured_date.before_or_equal' => 'Дата не может быть в будущем',
            'occured_hour.required' => 'Укажите час укуса',
            'infection.required' => 'Выберите статус заражения',
            'infection.in' => 'Некорректный статус заражения',
            'anamnesis.max' => 'Описание не более 400 символов',
        ];
    }
}
