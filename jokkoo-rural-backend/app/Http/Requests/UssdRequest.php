<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/** Format "Africa's Talking" : sessionId, phoneNumber, text (choix séparés par *). */
class UssdRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'sessionId' => ['required', 'string', 'max:100'],
            'phoneNumber' => ['required', 'string', 'max:20'],
            'text' => ['nullable', 'string', 'max:200'],   // vide au premier appel
        ];
    }

    // Un USSD attend du texte brut (CON/END), pas du JSON d'erreur
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response('END Requête invalide.', 200, ['Content-Type' => 'text/plain; charset=UTF-8']));
    }
}
