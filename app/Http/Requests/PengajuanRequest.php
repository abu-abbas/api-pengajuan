<?php

namespace App\Http\Requests;

use App\Enums\PengajuanStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PengajuanRequest extends FormRequest
{
    public function authorize(): bool
    {
        $pengajuan = $this->route('pengajuan');

        return ! $pengajuan || $this->user()->can('update', $pengajuan);
    }

    public function validationData(): array
    {
        return $this->post();
    }

    public function rules(): array
    {
        return [
            'user_id' => ['missing'],
            'is_admin' => ['missing'],
            'ruangan_id' => ['bail', 'required', 'integer', 'min:1', 'exists:ruangans,id'],
            'judul_kegiatan' => ['required', 'string', 'max:255'],
            'tanggal' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'jam_mulai' => ['required', 'date_format:H:i'],
            'jam_selesai' => ['bail', 'required', 'date_format:H:i', 'after:jam_mulai'],
            'status' => ['sometimes', Rule::enum(PengajuanStatus::class)],
        ];
    }
}
