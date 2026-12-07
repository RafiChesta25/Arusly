<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'start_date' => [
                'required_with:end_date',
                'date_format:Y-m-d',
            ],

            'end_date' => [
                'required_with:start_date',
                'date_format:Y-m-d',
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (
                $validator->errors()->has('start_date')
                || $validator->errors()->has('end_date')
            ) {
                return;
            }

            $startDate = $this->input('start_date');
            $endDate = $this->input('end_date');

            if ($startDate === null || $endDate === null) {
                return;
            }

            if ($endDate < $startDate) {
                $validator->errors()->add(
                    'end_date',
                    'Tanggal akhir tidak boleh sebelum tanggal awal.'
                );
            }
        });
    }
}
