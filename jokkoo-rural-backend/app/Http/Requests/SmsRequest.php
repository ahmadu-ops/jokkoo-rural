<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** SMS entrant : {from, text}. */
class SmsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'from' => ['required', 'string', 'max:20'],
            'text' => ['required', 'string', 'max:1000'],
        ];
    }
}
