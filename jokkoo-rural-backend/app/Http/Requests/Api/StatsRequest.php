<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class StatsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // les droits sont vérifiés par le cloisonnement, les policies et le middleware de rôle
    }

    public function rules(): array
    {
        return ['mois' => ['required', 'regex:/^\\d{4}-(0[1-9]|1[0-2])$/']];
    }
}
