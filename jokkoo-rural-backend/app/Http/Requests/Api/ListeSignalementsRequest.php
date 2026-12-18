<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class ListeSignalementsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // les droits sont vérifiés par le cloisonnement, les policies et le middleware de rôle
    }

    public function rules(): array
    {
        return [
            'village' => ['nullable', 'string', 'max:10'],
            'type' => ['nullable', 'in:NAI,DEC,PAN'],
            'statut' => ['nullable', 'in:RECU,RAPPELE,REMONTE,REGLE'],
            'canal' => ['nullable', 'in:SMS,USSD,APPEL'],
            'responsable' => ['nullable', 'string', 'max:10'],
            'du' => ['nullable', 'date_format:Y-m-d'],
            'au' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:du'],
            'q' => ['nullable', 'string', 'max:100'],
            'tri' => ['nullable', 'in:date_reception,statut,code_village,type'],
            'ordre' => ['nullable', 'in:asc,desc'],
            'page' => ['nullable', 'integer', 'min:1'],
            'par_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
