<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class ResponsableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // les droits sont vérifiés par le cloisonnement, les policies et le middleware de rôle
    }

    // Le numéro est comparé et stocké en chiffres uniquement (comme dans la base fournie)
    protected function prepareForValidation(): void
    {
        if ($this->has('telephone')) {
            $this->merge(['telephone' => \App\Support\Telephone::normaliser((string) $this->input('telephone'))]);
        }
    }

    public function rules(): array
    {
        $p = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'recoit' => [$p, 'string', 'max:50'],
            'fonction' => [$p, 'string', 'max:150'],
            'structure' => [$p, 'string', 'max:150'],
            'nom' => [$p, 'string', 'max:150'],
            'telephone' => [$p, 'string', 'regex:/^[0-9]{8,20}$/'],
        ];
    }
}
