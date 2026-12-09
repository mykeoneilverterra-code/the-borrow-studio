<?php
namespace App\Http\Requests;
use Illuminate\Foundation\Http\FormRequest;
class ResetAdminPasswordRequest extends FormRequest
{
    public function authorize(): bool { return true; }
    public function rules(): array
    {
        return [
            'email' => ['required','email','max:255'],
            'token' => ['required','string','max:255'],
            'password' => ['required','string','min:12','confirmed'],
        ];
    }
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => strtolower(trim($this->input('email')))]);
        }
    }
}
