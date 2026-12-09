<?php

namespace App\Http\Requests;

use App\Models\OutreachTemplate;
use Closure;

class OutreachTemplateRequest extends Request
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $unknown = function (string $attribute, mixed $value, Closure $fail): void {
            $text = trim((string) $this->input('subject').' '.(string) $this->input('body'));
            foreach (OutreachTemplate::unknownPlaceholders($text) as $name) {
                $fail('Unknown placeholder: {{'.$name.'}}');
            }
        };

        return [
            'name' => ['required', 'string', 'max:100'],
            'channel' => ['required', 'in:email,instagram'],
            'subject' => [
                'nullable',
                'string',
                'max:150',
                'required_if:channel,email',
                'prohibited_if:channel,instagram',
            ],
            'body' => ['required', 'string', 'max:4000', $unknown],
            'is_follow_up' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ];
    }
}
