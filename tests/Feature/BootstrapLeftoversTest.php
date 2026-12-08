<?php

namespace Tests\Feature;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * The views are Tailwind only (#2515): a Bootstrap class does nothing here,
 * since no Bootstrap stylesheet is loaded.
 */
class BootstrapLeftoversTest extends TestCase
{
    public function test_no_view_uses_a_bootstrap_class(): void
    {
        $bootstrap = '/^(?:btn-(?:primary|secondary|default|success|danger|warning|info|link|sm|lg|xs|block|group)|col-(?:xs|sm|md|lg|xl)-\d+|form-(?:control|check|check-input|check-label|inline|horizontal)|container-fluid|pull-(?:left|right)|glyphicon\S*|panel-\S+|well|label-(?:default|primary|success|info|warning|danger)|alert-\S+|navbar\S*|input-group\S*|list-group\S*|card-(?:body|header|title|footer|text)|d-(?:flex|none|block|inline|inline-block)|text-(?:info|danger)|badge-(?:primary|secondary|success|danger|warning|info|pill)|help-block|img-(?:responsive|fluid|thumbnail)|hidden-(?:xs|sm|md|lg)|visible-(?:xs|sm|md|lg)\S*)$/';
        $found = [];

        foreach ((new Finder())->files()->in(resource_path('views'))->name('*.blade.php')->exclude(['emails', 'vendor']) as $file) {
            preg_match_all('/class="([^"]*)"/', $file->getContents(), $attributes);
            foreach ($attributes[1] as $classes) {
                foreach (preg_split('/\s+/', preg_replace('/\{\{.*?\}\}/', ' ', $classes), -1, PREG_SPLIT_NO_EMPTY) as $class) {
                    if (preg_match($bootstrap, $class)) {
                        $found[] = $file->getRelativePathname().' '.$class;
                    }
                }
            }
        }

        $this->assertSame([], array_values(array_unique($found)));
    }
}
