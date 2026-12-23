<?php

namespace App\Http\Requests;

use App\Rules\InstagramHandle;
use App\Rules\VisibleEntity;
use Illuminate\Validation\Rule;

class SeriesPatchRequest extends Request
{
    protected function prepareForValidation(): void
    {
        InstagramHandle::normalizeInput($this);
    }

    public function authorize(): bool
    {
        return true;
    }

    /**
     * PATCH semantics: every rule is `sometimes`, so only fields present in
     * the request body are validated. Constraints themselves match SeriesRequest.
     *
     * Note: the conditional occurrence_week_id/occurrence_day_id "required when
     * occurrence_type_id is monthly/weekly/etc." rules from SeriesRequest are
     * intentionally NOT enforced here. PATCH callers may update only some
     * fields, and inferring the resulting full-resource state would require
     * loading the model and merging — out of scope for partial-update validation.
     */
    public function rules(): array
    {
        $seriesId = $this->route('series')->id ?? null;

        return [
            'name' => ['sometimes', 'required', 'min:3', 'max:255'],
            'slug' => [
                'sometimes',
                'required',
                'string',
                'regex:/^[a-z0-9-]+$/',
                Rule::unique('series', 'slug')->ignore($seriesId),
            ],
            'short' => ['sometimes', 'required', 'min:3', 'max:255'],
            'length' => ['sometimes', 'integer'],
            'event_type_id' => ['sometimes', 'required'],
            'visibility_id' => ['sometimes', 'required'],
            'presale_price' => ['sometimes', 'nullable', 'numeric', 'between:0,999.99'],
            'door_price' => ['sometimes', 'nullable', 'numeric', 'between:0,999.99'],
            'occurrence_type_id' => ['sometimes', 'required'],
            'primary_link' => ['sometimes', 'nullable', 'url:http,https', 'max:255'],
            'ticket_link' => ['sometimes', 'nullable', 'url:http,https', 'max:255'],
            'occurrence_week_id' => ['sometimes', 'nullable'],
            'occurrence_day_id' => ['sometimes', 'nullable'],
            'description' => 'sometimes|nullable|string',
            'venue_id' => ['sometimes', 'nullable', 'integer', VisibleEntity::for($this->route('series'))],
            'promoter_id' => ['sometimes', 'nullable', 'integer', VisibleEntity::for($this->route('series'))],
            'founded_at' => 'sometimes|nullable|date',
            'cancelled_at' => 'sometimes|nullable|date',
            'soundcheck_at' => 'sometimes|nullable|date',
            'door_at' => 'sometimes|nullable|date',
            'start_at' => 'sometimes|nullable|date',
            'end_at' => 'sometimes|nullable|date',
            'min_age' => 'sometimes|nullable|integer|min:0|max:99',
            'hold_date' => 'sometimes|nullable|boolean',
            'facebook_username' => 'sometimes|nullable|string|max:64',
            'instagram_username' => ['sometimes', 'nullable', 'string', new InstagramHandle()],
            'twitter_username' => 'sometimes|nullable|string|max:64',
            'created_by' => 'sometimes|nullable|integer|exists:users,id',
            'entity_list' => 'sometimes|nullable|array',
            'entity_list.*' => ['integer', VisibleEntity::for($this->route('series'))],
        ];
    }
}
