<?php

namespace App\Http\Requests;

use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $category = $this->route('category');

        return $category instanceof Category
            ? $this->user()?->can('update', $category) === true
            : $this->user()?->can('create', Category::class) === true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => Str::squish($this->input('name'))]);
        }
    }

    public function rules(): array
    {
        $unique = Rule::unique('categories', 'name');
        if ($this->route('category') instanceof Category) {
            $unique->ignore($this->route('category'));
        }

        return ['name' => ['required', 'string', 'max:120', $unique]];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || $this->route('category') instanceof Category) {
                return;
            }
            $slug = Str::slug($this->input('name'));
            if ($slug === '' || strlen($slug) > 255) {
                $validator->errors()->add('name', 'Choose a name that can form a valid category link.');
            } elseif (Category::where('slug', $slug)->exists()) {
                $validator->errors()->add('name', 'This name would duplicate an existing category link. Choose a different name.');
            }
        }];
    }
}
