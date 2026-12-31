<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VerifyEmailsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'emails' => [
                'required',
                'string',
                'max:' . (int) config('reacher.max_emails_per_batch', 5000) * 100,
            ],
            'name' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'emails.required' => 'Paste at least one email address.',
            'emails.max' => 'Input too large. Split very large lists into smaller batches.',
        ];
    }
}
