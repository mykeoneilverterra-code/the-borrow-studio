<?php
namespace App\Http\Requests;
use Illuminate\Foundation\Http\FormRequest;
class UpdateStaffRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()?->can('manage-staff') === true; }
    public function rules(): array
    {
        return [
            'role' => ['required','in:manager,staff'],
            'active' => ['required','boolean'],
        ];
    }
}
