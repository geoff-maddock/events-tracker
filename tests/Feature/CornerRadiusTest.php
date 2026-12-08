<?php

namespace Tests\Feature;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Corner radii (#2515): cards, controls, buttons and chips are rounded-lg,
 * pills and avatars rounded-full, and only something under about 24px tall
 * (a checkbox, inline code, a tiny chip) is the small "rounded".
 */
class CornerRadiusTest extends TestCase
{
    public function test_views_and_styles_use_no_other_radius(): void
    {
        $offenders = [];

        $files = (new Finder())->files()
            ->in([resource_path('views'), resource_path('css'), resource_path('assets/js'), public_path('js')])
            ->name(['*.blade.php', '*.css', '*.js'])
            ->notName('*.min.js')
            // emails are styled inline, and Wrapped is a standalone page with its own look
            ->exclude(['emails', 'vendor', 'wrapped'])
            ->notName('wrapped*');

        foreach ($files as $file) {
            if (preg_match_all('/(?<![\w-])rounded-(?:[tblr]{1,2}-)?(?:xs|sm|md|xl|2xl|3xl)(?![\w-])/', $file->getContents(), $found)) {
                $offenders[$file->getRelativePathname()] = array_values(array_unique($found[0]));
            }
        }

        $this->assertSame([], $offenders, 'Use rounded-lg (or rounded-full for a pill or avatar) instead.');
    }
}
