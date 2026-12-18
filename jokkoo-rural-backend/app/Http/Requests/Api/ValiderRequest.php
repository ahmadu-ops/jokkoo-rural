<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class ValiderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // les droits sont vérifiés par le cloisonnement, les policies et le middleware de rôle
    }

    public function rules(): array
    {
        return [
            'type' => ['required', 'in:PAN,NAI,DEC'],
            'equipement' => ['required_if:type,PAN', 'nullable', 'in:forage,lampadaire,ecole,poste_sante,autre'],
            'code_village' => ['nullable', 'string', 'exists:villages,code'],
            'commentaire' => ['nullable', 'string', 'max:500'],
        ];
    }
}
