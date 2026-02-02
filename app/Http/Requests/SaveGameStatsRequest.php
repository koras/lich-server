<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveGameStatsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Или добавьте проверку авторизации
    }

    public function rules(): array
    {
        return [
            'session_id' => 'required|integer',
            'team' => 'required|integer|in:1,2',
            'is_win' => 'required|boolean',
            'total_damage' => 'required|integer|min:0',
            'total_kills' => 'required|integer|min:0',
            'timestamp_utc' => 'required|date',
            'hash' => 'required|string|size:64', // SHA256 всегда 64 символа
            'damage_by_hero_json' => 'required|json',
            'kills_by_hero_json' => 'required|json',
        ];
    }

    public function messages(): array
    {
        return [
            'session_id.required' => 'ID сессии обязателен',
            'hash.size' => 'Хэш должен быть длиной 64 символа',
            'damage_by_hero_json.json' => 'damage_by_hero_json должен быть валидным JSON',
        ];
    }

    public function prepareForValidation(): void
    {
        // Преобразуем строковые значения в нужные типы
        $this->merge([
            'session_id' => (int) $this->session_id,
            'team' => (int) $this->team,
            'is_win' => (bool) $this->is_win,
            'total_damage' => (int) $this->total_damage,
            'total_kills' => (int) $this->total_kills,
        ]);
    }
}
