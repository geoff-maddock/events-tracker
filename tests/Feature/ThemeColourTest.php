<?php

namespace Tests\Feature;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Colours come from the theme (#2411, #2515): a fixed palette shade such as
 * text-green-500 reads well on one of the light and dark themes and badly on
 * the other. Use a token (text-success, bg-destructive, bg-muted, …), or give
 * the class a dark: sibling for the same property on its line.
 */
class ThemeColourTest extends TestCase
{
    private const SHADES = 'slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose';

    /**
     * Views that keep fixed shades, how many, and why. Black and white are not
     * counted anywhere: they are scrims and the text on photos.
     */
    private const FIXED = [
        'users/show-tw.blade.php'                 => [7, 'count pills: amber with black text, the same in both themes'],
        'users/status-dot.blade.php'              => [5, 'status dots: a colour per account status'],
        'partials/photo-gallery-tw.blade.php'     => [6, 'buttons that sit on a photo'],
        'entities/card-tw.blade.php'              => [1, 'the Inactive chip, which sits on a photo'],
        'partials/search-autocomplete.blade.php'  => [1, 'the see-through highlight of a search match'],
    ];

    public function test_no_view_uses_a_fixed_shade_without_a_dark_sibling(): void
    {
        $found = [];
        $token = '/(?<![\w\/-])((?:[a-z0-9\[\]&>.-]+:)*)((?:bg|text|border|ring|from|to|via|fill|stroke|divide|outline|decoration|placeholder|accent|shadow)-(?:'.self::SHADES.')-\d{2,3}(?:\/\d+)?)(?![\w-])/';

        foreach ((new Finder())->files()->in(resource_path('views'))->name('*.blade.php')->exclude(['emails', 'vendor']) as $file) {
            $path = str_replace('\\', '/', $file->getRelativePathname());
            $count = 0;

            foreach (explode("\n", $file->getContents()) as $line) {
                if (!preg_match_all($token, $line, $matches, PREG_SET_ORDER)) {
                    continue;
                }
                // the properties this line gives a dark-theme shade for
                $dark = [];
                foreach ($matches as $match) {
                    if (str_contains($match[1], 'dark:')) {
                        $dark[strtok($match[2], '-')] = true;
                    }
                }
                foreach ($matches as $match) {
                    if (!str_contains($match[1], 'dark:') && !isset($dark[strtok($match[2], '-')])) {
                        $count++;
                    }
                }
            }

            if ($count !== (self::FIXED[$path][0] ?? 0)) {
                $found[$path] = $count;
            }
        }

        $this->assertSame([], $found, 'Fixed colour classes without a dark: sibling in these views (count shown); use a theme token (text-success, bg-destructive, bg-muted, …), add the dark: shade, or correct FIXED.');
    }

    public function test_the_exemptions_still_exist(): void
    {
        foreach (array_keys(self::FIXED) as $path) {
            $this->assertFileExists(resource_path('views/'.$path), $path.' is gone: remove it from FIXED');
        }
    }

    public function test_the_theme_defines_the_text_tokens_for_both_themes(): void
    {
        $css = file_get_contents(resource_path('css/tailwind.css'));

        foreach (['--success-text', '--warning-text', '--destructive-text'] as $token) {
            $this->assertSame(2, substr_count($css, $token . ':'), $token);
        }
    }
}
