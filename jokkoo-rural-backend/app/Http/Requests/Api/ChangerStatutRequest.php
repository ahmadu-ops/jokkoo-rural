<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class ChangerStatutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // les droits sont vérifiés par le cloisonnement, les policies et le middleware de rôle
    }

    public function rules(): array
    {
        return [
            // Valeur inconnue => 422 VALIDATION ; valeur connue mais transition interdite => 422 TRANSITION_INVALIDE
            'statut' => ['required', 'in:RECU,RAPPELE,REMONTE,REGLE'],
            'commentaire' => ['nullable', 'string', 'max:500'],
        ];
    }
}
