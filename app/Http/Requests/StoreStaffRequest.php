<?php
namespace App\Http\Requests;
use Illuminate\Foundation\Http\FormRequest;
class StoreStaffRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()?->can('manage-staff') === true; }
    public function rules(): array
    {
        return [
            'name' => ['required','string','max:120'],
            'email' => ['required','email','max:255','unique:users,email'],
            'password' => ['required','string','min:12','confirmed'],
            'role' => ['required','in:manager,staff'],
        ];
    }
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => strtolower(trim($this->input('email')))]);
        }
    }
}
