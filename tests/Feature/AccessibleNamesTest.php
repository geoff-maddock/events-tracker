<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\Event;
use App\Models\Series;
use App\Models\Visibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Every link, button, form control and image of the main public pages has a
 * name a screen reader can say (#2515). It reads the HTML the server sends, so
 * markup a script adds later (the lightbox, select2, embeds) is not covered.
 */
class AccessibleNamesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withExceptionHandling();
    }

    public function test_the_main_public_pages_have_no_unnamed_control_or_image(): void
    {
        $event = Event::factory()->create(['visibility_id' => Visibility::VISIBILITY_PUBLIC, 'start_at' => now()->addDays(2)]);
        $series = Series::factory()->create(['visibility_id' => Visibility::VISIBILITY_PUBLIC]);
        $entity = Entity::factory()->create();

        $pages = [
            '/', '/events', '/events?view=posters', '/events/tonight', '/entities', '/series', '/tags', '/calendar',
            '/threads/all', '/search?keyword=a', '/login', '/register', '/about', '/help',
            '/events/'.$event->slug, '/series/'.$series->slug, '/entities/'.$entity->slug,
        ];

        $unnamed = [];
        foreach ($pages as $page) {
            $html = $this->get($page)->assertOk()->getContent();
            foreach ($this->unnamed($html) as $element) {
                $unnamed[$element][] = $page;
            }
        }

        $report = collect($unnamed)->map(fn (array $on, string $element) => $element.'  on '.implode(', ', array_unique($on)))->implode("\n");
        $this->assertSame([], array_keys($unnamed), "Elements with no accessible name:\n".$report);
    }

    /**
     * The opening tags of the elements of a page that have no accessible name.
     *
     * @return array<int, string>
     */
    private function unnamed(string $html): array
    {
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);

        $found = [];
        $said = fn (\DOMElement $el, string $attribute) => '' !== trim($el->getAttribute($attribute));

        foreach ($xpath->query('//body//a[@href] | //body//button | //body//*[@role="button"]') as $el) {
            if (!$el instanceof \DOMElement) {
                continue;
            }
            if ($this->insideSkipped($el) || $said($el, 'aria-label') || $said($el, 'aria-labelledby') || $said($el, 'title')) {
                continue;
            }
            // its text, less the parts a screen reader doesn't get
            $text = '';
            foreach ($xpath->query('.//text()[not(ancestor::*[@aria-hidden="true"]) and not(ancestor::script) and not(ancestor::style)]', $el) as $node) {
                $text .= $node->nodeValue;
            }
            $named = '' !== trim($text)
                || $xpath->query('.//img[normalize-space(@alt) != ""] | .//*[normalize-space(@aria-label) != ""] | .//*[@x-text]', $el)->length > 0;
            if (!$named) {
                $found[] = $this->openingTag($el);
            }
        }

        foreach ($xpath->query('//body//input | //body//select | //body//textarea') as $el) {
            if (!$el instanceof \DOMElement) {
                continue;
            }
            $type = strtolower($el->getAttribute('type'));
            if ($this->insideSkipped($el) || in_array($type, ['hidden', 'submit', 'button', 'reset', 'image'], true)
                || $said($el, 'aria-label') || $said($el, 'aria-labelledby') || $said($el, 'title')) {
                continue;
            }
            $id = $el->getAttribute('id');
            $labelled = ('' !== $id && $xpath->query('//label[@for="'.$id.'"]')->length > 0)
                || $xpath->query('ancestor::label', $el)->length > 0;
            if (!$labelled) {
                $found[] = $this->openingTag($el);
            }
        }

        foreach ($xpath->query('//body//img[not(@alt)]') as $el) {
            if (!$el instanceof \DOMElement) {
                continue;
            }
            if (!$this->insideSkipped($el)) {
                $found[] = $this->openingTag($el);
            }
        }

        return array_values(array_unique($found));
    }

    /** Markup that isn't the page's own: a template a script fills in, or the no-script fallback. */
    private function insideSkipped(\DOMElement $el): bool
    {
        for ($node = $el->parentNode; $node instanceof \DOMElement; $node = $node->parentNode) {
            if (in_array($node->nodeName, ['template', 'noscript', 'script'], true)) {
                return true;
            }
        }

        return false;
    }

    private function openingTag(\DOMElement $el): string
    {
        $attributes = [];
        foreach (['id', 'name', 'type', 'href', 'class', 'src'] as $name) {
            if ($el->hasAttribute($name)) {
                $attributes[] = $name.'="'.mb_substr($el->getAttribute($name), 0, 60).'"';
            }
        }

        return '<'.$el->nodeName.' '.implode(' ', $attributes).'>';
    }
}
