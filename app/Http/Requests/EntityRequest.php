<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizesSlug;
use App\Models\EntityStatus;
use App\Rules\InstagramHandle;
use Illuminate\Validation\Rule;

class EntityRequest extends Request
{
    use NormalizesSlug {
        prepareForValidation as normalizeSlug;
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeSlug();
        InstagramHandle::normalizeInput($this);
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $entitySlug = $this->route('entity')->id ?? null;

        return [
            'name' => 'required|min:3|max:255',
            'slug' => [
                'required',
                'string',
                'regex:/^[a-z0-9-]+$/',
                Rule::unique('entities', 'slug')->ignore($entitySlug),
            ],
            'short' => 'required|max:255',
            'description' => 'required',
            'entity_type_id' => 'required',
            // only an admin may make an entity unlisted: nobody else could see it afterwards
            'entity_status_id' => ['required', ...EntityStatus::assignableRule($this->user())],
            // started_at is stored in a MySQL TIMESTAMP column (valid range 1970–2038),
            // so keep it inside safe bounds to avoid a 500 from out-of-range dates.
            'started_at' => 'nullable|date|after_or_equal:1971-01-01|before_or_equal:2037-12-31',
            // owners panel, only applied for users who can grant entity ownership
            'owner_list' => 'nullable|array',
            'owner_list.*' => 'integer|exists:users,id',
            // the rest of the form's fields, so controllers can save validated() alone (#2180)
            'facebook_username' => 'nullable|string|max:64',
            'instagram_username' => ['nullable', 'string', new InstagramHandle()],
            'twitter_username' => 'nullable|string|max:64',
            'role_list' => 'nullable|array',
            'role_list.*' => 'integer|exists:roles,id',
        ];
    }
}
