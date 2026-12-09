<?php
namespace App\Http\Requests;
use Illuminate\Foundation\Http\FormRequest;
class ForgotAdminPasswordRequest extends FormRequest
{
    public function authorize(): bool { return true; }
    public function rules(): array
    {
        return [
            'email' => ['required','email','max:255'],
        ];
    }
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => strtolower(trim($this->input('email')))]);
        }
    }
}
