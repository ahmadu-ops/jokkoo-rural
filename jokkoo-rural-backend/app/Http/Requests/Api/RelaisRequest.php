<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class RelaisRequest extends FormRequest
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
        $creation = $this->isMethod('POST');
        $p = $creation ? 'required' : 'sometimes';
        $id = $this->route('id_relais');

        return [
            'nom_relais' => [$p, 'string', 'max:150'],
            'role' => [$p, 'in:chef_de_village,relais_sante'],
            'priorite' => ['nullable', 'integer', 'min:1', 'max:9'],
            'code_village' => [$p, 'string', 'exists:villages,code'],
            'telephone' => [$p, 'string', 'regex:/^[0-9]{8,20}$/', 'unique:relais,telephone'.($id ? ','.$id.',id_relais' : '')],
            'actif' => ['nullable', 'boolean'],
        ];
    }
}
