<?php

namespace App\Http\Requests;

use App\Rules\InstagramHandle;
use App\Rules\VisibleEntity;
use App\Http\Requests\Request;
use Illuminate\Validation\Rule;

class SeriesRequest extends Request
{
    protected function prepareForValidation(): void
    {
        InstagramHandle::normalizeInput($this);
    }

   // Define constant for the occurrence type
    const OCCURRENCE_TYPE_NO_SCHEDULE = 1;
    const OCCURRENCE_TYPE_WEEKLY = 2;
    const OCCURRENCE_TYPE_BIWEEKLY = 3;
    const OCCURRENCE_TYPE_MONTHLY = 4;
    const OCCURRENCE_TYPE_BIMONTHLY = 5;
    
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;  // we have no users yet
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $seriesSlug = $this->route('series')->id ?? null;

        $rules = [
            'name' => 'required|min:3|max:255',
            'slug' => [
                'required',
                'string',
                'regex:/^[a-z0-9-]+$/',
                Rule::unique('series', 'slug')->ignore($seriesSlug),
            ],
            'short' => 'required|min:3|max:255',
            'length' => 'nullable|integer',
            'event_type_id' => 'required',
            'visibility_id' => 'required',
            'presale_price' => 'nullable|numeric|between:0,999.99',
            'door_price' => 'nullable|numeric|between:0,999.99',
            'occurrence_type_id' => 'required',
            'primary_link' => ['nullable','url:http,https','max:255'],
            'ticket_link' => ['nullable','url:http,https','max:255'],
            'occurrence_week_id' => 'nullable',
            'occurrence_day_id' => 'nullable',
            // the rest of the form's fields, so controllers can save validated() alone (#2180);
            // created_by is only honoured for admins (#2165)
            'description' => 'nullable|string',
            'venue_id' => ['nullable', 'integer', VisibleEntity::for($this->route('series'))],
            'promoter_id' => ['nullable', 'integer', VisibleEntity::for($this->route('series'))],
            'founded_at' => 'nullable|date',
            'cancelled_at' => 'nullable|date',
            'soundcheck_at' => 'nullable|date',
            'door_at' => 'nullable|date',
            'start_at' => 'nullable|date',
            'end_at' => 'nullable|date',
            'min_age' => 'nullable|integer|min:0|max:99',
            'hold_date' => 'nullable|boolean',
            'facebook_username' => 'nullable|string|max:64',
            'instagram_username' => ['nullable', 'string', new InstagramHandle()],
            'twitter_username' => 'nullable|string|max:64',
            'created_by' => 'nullable|integer|exists:users,id',
            'entity_list' => 'nullable|array',
            'entity_list.*' => ['integer', VisibleEntity::for($this->route('series'))],
        ];
        
        // Add conditional validation rules for monthly occurrence type
        if ($this->input('occurrence_type_id') == self::OCCURRENCE_TYPE_MONTHLY ) {
            $rules['occurrence_week_id'] = 'required';
            $rules['occurrence_day_id'] = 'required';
        }
        
        if ($this->input('occurrence_type_id') == self::OCCURRENCE_TYPE_BIMONTHLY ) {
            $rules['occurrence_week_id'] = 'required';
            $rules['occurrence_day_id'] = 'required';
        }

        if ($this->input('occurrence_type_id') == self::OCCURRENCE_TYPE_WEEKLY ) {
            $rules['occurrence_day_id'] = 'required';
        }

        if ($this->input('occurrence_type_id') == self::OCCURRENCE_TYPE_BIWEEKLY ) {
            $rules['occurrence_day_id'] = 'required';
        }

        return $rules;
    }

    public function messages()
    {
        return [
            'name.required' => 'A series name is required',
            'name.min' => 'A series name must be at least 3 characters',
            'name.max' => 'A series name must be less than 255 characters',
            'slug.required' => 'A series slug is required',
            'slug.min' => 'A series slug must be at least 3 characters',
            'slug.max' => 'A series slug must be less than 255 characters',
            'short.required' => 'A series short description is required',
            'short.min' => 'A series short description must be at least 3 characters',
            'short.max' => 'A series short description must be less than 255 characters',
            'event_type_id.required' => 'An event type is required',
            'visibility_id.required' => 'A visibility is required',
            'occurrence_type_id.required' => 'An occurrence type is required',
            'occurrence_week_id.required' => 'An occurrence week is required for this occurrence type',
            'occurrence_day_id.required' => 'An occurrence day is required for this occurrence type',
            'primary_link.url' => 'A primary link must be a valid URL starting with http:// or https:// or blank',
            'primary_link.max' => 'A primary link must be less than 255 characters',
            'ticket_link.url' => 'A ticket link must be a valid URL starting with http:// or https:// or blank',
            'ticket_link.max' => 'A ticket link must be less than 255 characters',
            'length.integer' => 'A series length must be an integer',
        ];
    }
}
