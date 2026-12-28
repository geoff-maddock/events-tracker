<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Form controls (#2515): a view's inputs, selects and textareas are the x-ui
 * components, so they share one look and pick up their group's error state.
 */
class FormControlsTest extends TestCase
{
    /**
     * Views that keep a raw control, how many, and why.
     */
    private const RAW = [
        'auth/register-tw.blade.php'              => [1, 'the honeypot, which nobody should see'],
        'auth/login-code-tw.blade.php'            => [1, 'the honeypot, which nobody should see'],
        'events/form.blade.php'                   => [1, 'a file picker, styled through its button'],
        'partials/image-analyze-panel.blade.php'  => [1, 'a hidden file picker opened by a button'],
        'partials/feedback-modal.blade.php'       => [2, 'the radio and checkbox behind the answer chips'],
        'partials/onboarding-modal.blade.php'     => [1, 'the checkbox behind a tag chip'],
        'partials/search-autocomplete.blade.php'  => [2, 'the search box, a combobox with its own styles per place'],
    ];

    public function test_no_view_writes_a_raw_form_control(): void
    {
        $found = [];

        // the shared components are where the raw elements live
        foreach ((new Finder())->files()->in(resource_path('views'))->name('*.blade.php')->exclude(['emails', 'vendor', 'components']) as $file) {
            $path = str_replace('\\', '/', $file->getRelativePathname());
            preg_match_all('/<(?:input|select|textarea)\b(?:[^>]|(?<=[-=])>)*/', $file->getContents(), $tags);
            $count = count(array_filter($tags[0], fn (string $tag) => !str_contains($tag, 'type="hidden"')));
            if ($count !== (self::RAW[$path][0] ?? 0)) {
                $found[$path] = $count;
            }
        }

        $this->assertSame([], $found, 'Raw <input>, <select> or <textarea> in these views (count shown); use x-ui.input, x-ui.select, x-ui.select-field, x-ui.textarea or x-ui.checkbox, or correct RAW.');
    }

    public function test_the_exemptions_still_exist(): void
    {
        foreach (array_keys(self::RAW) as $path) {
            $this->assertFileExists(resource_path('views/'.$path), $path.' is gone: remove it from RAW');
        }
    }

    public function test_inputs_and_selects_are_one_height(): void
    {
        $input = Blade::render('<x-ui.input name="name" />');
        $select = Blade::render('<x-ui.select name="type"><option>One</option></x-ui.select>');

        $this->assertStringContainsString('h-[2.625rem]', $input);
        $this->assertStringContainsString('h-[2.625rem]', $select);
    }

    public function test_a_list_box_is_not_held_to_one_line(): void
    {
        $html = Blade::render('<x-ui.select name="tags[]" multiple size="6"><option>One</option></x-ui.select>');

        $this->assertStringNotContainsString('h-[2.625rem]', $html);
        $this->assertStringContainsString('multiple', $html);
        $this->assertStringContainsString('size="6"', $html);
    }

    public function test_a_select_takes_its_error_from_the_form_group(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-ui.form-group name="tag_list" label="Tags" error="Pick a tag">
                <x-ui.select name="tag_list[]" id="tag_list" multiple></x-ui.select>
            </x-ui.form-group>
            BLADE);

        $this->assertStringContainsString('aria-invalid="true"', $html);
        $this->assertStringContainsString('aria-describedby="tag_list-error"', $html);
    }

    public function test_alpine_bindings_pass_through_a_control(): void
    {
        $html = Blade::render('<x-ui.checkbox ::value="item.id" x-model.number="selected" @change="go($event)" />');

        $this->assertStringContainsString(':value="item.id"', $html);
        $this->assertStringContainsString('x-model.number="selected"', $html);
        $this->assertStringContainsString('@change="go($event)"', $html);
    }
}
