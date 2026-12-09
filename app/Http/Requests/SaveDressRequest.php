<?php
namespace App\Http\Requests;
use App\Models\Dress;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
class SaveDressRequest extends FormRequest
{
    public function authorize(): bool
    {
        $dress = $this->route('dress');
        return $dress instanceof Dress ? $this->user()?->can('update', $dress) === true : $this->user()?->can('create', Dress::class) === true;
    }
    public function rules(): array
    {
        $dress = $this->route('dress');
        return [
            'category_id' => 'required|integer|exists:categories,id',
            'occasion_selection' => ['sometimes', 'in:1'],
            'additional_category_ids' => ['sometimes', 'array', 'max:100'],
            'additional_category_ids.*' => ['required', 'integer', 'distinct', 'exists:categories,id'],
            'name' => 'required|string|max:255',
            'slug' => ['required', 'alpha_dash', 'max:255', Rule::unique('dresses', 'slug')->ignore($dress?->id)],
            'size' => 'required|string|max:20',
            'color' => 'required|string|max:50',
            'description' => 'nullable|string|max:2000',
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:min_width=500,min_height=650'],
            'restore_original' => ['nullable', 'boolean'],
            'rental_price' => 'required|numeric|min:0|max:9999999',
            'deposit' => 'required|numeric|min:0|max:9999999',
            'is_active' => 'required|boolean',
            'is_featured' => 'required|boolean',
        ];
    }
}
