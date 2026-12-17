<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/** Passerelle d'appel : callId, phoneNumber, digits? (touches), recording? (référence du fichier audio). */
class VoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'callId' => ['required', 'string', 'max:100'],
            'phoneNumber' => ['required', 'string', 'max:20'],
            'digits' => ['nullable', 'string', 'max:20', 'regex:/^[0-9*#]*$/'],
            'recording' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json(['actions' => [
            ['say' => 'Requête invalide.'],
            ['hangup' => true],
        ]]));
    }
}
