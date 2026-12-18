<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class AffecterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // les droits sont vérifiés par le cloisonnement, les policies et le middleware de rôle
    }

    public function rules(): array
    {
        return ['id_responsable' => ['required', 'string', 'exists:responsables,id_responsable']];
    }
}
