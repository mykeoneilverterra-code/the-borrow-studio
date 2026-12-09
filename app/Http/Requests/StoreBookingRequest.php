<?php
namespace App\Http\Requests;
use Illuminate\Foundation\Http\FormRequest;
class StoreBookingRequest extends FormRequest
{
    public function authorize(): bool { return true; }
    public function rules(): array
    {
        return [
            'dress_id' => ['required', 'integer', 'exists:dresses,id'],
            'customer_name' => ['required', 'string', 'max:150'],
            'delivery_address' => ['required', 'string', 'max:1000'],
            'phone' => ['required', 'string', 'max:40'],
            'gcash_number' => ['nullable', 'regex:/^09\d{9}$/'],
            'fulfillment_method' => ['nullable', 'in:delivery'],
            'payment_preference' => ['nullable', 'in:cash,gcash,bank_transfer'],
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now('Asia/Manila')->toDateString()],
            'return_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'accept_terms' => ['required', 'accepted'],
        ];
    }
}
