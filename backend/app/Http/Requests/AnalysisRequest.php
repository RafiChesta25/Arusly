<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AnalysisRequest extends FormRequest
{
    private const TZ = 'Asia/Jakarta';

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

            if ($startDate === null && $endDate === null) {
                return;
            }

            if ($startDate === null || $endDate === null) {
                return;
            }

            if ($endDate < $startDate) {
                $validator->errors()->add(
                    'end_date',
                    'Tanggal akhir tidak boleh sebelum tanggal awal.'
                );
            }

            $today = CarbonImmutable::now(self::TZ)->toDateString();

            if ($endDate > $today) {
                $validator->errors()->add(
                    'end_date',
                    'Tanggal akhir tidak boleh melebihi hari ini.'
                );
            }
        });
    }
}
