<?php

namespace App\Http\Requests;

use App\Enums\PengajuanStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexPengajuanRequest extends FormRequest
{
    public function validationData(): array
    {
        return $this->query();
    }

    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::enum(PengajuanStatus::class)],
            'sort' => ['sometimes', 'string', Rule::in(['created_at', 'tanggal', 'jam_mulai', 'status'])],
            'order' => ['sometimes', 'string', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'integer', 'between:1,100000'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
