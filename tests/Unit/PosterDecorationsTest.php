<?php

namespace Tests\Unit;

use App\Services\Posters\PosterDecorations;
use PHPUnit\Framework\TestCase;

/**
 * The extras a poster can be sprinkled with, turned on and off from the query string.
 */
class PosterDecorationsTest extends TestCase
{
    public function test_only_known_sets_are_read_each_once_in_picker_order(): void
    {
        $this->assertSame(['fruit', 'plants'], PosterDecorations::parse('plants, fruit,nonsense,fruit'));
        $this->assertSame([], PosterDecorations::parse(['fruit']));
        $this->assertSame([], PosterDecorations::parse(null));
        $this->assertSame([], PosterDecorations::parse('../../etc'));
    }

    public function test_a_set_toggles_on_and_off(): void
    {
        $this->assertSame('fruit,animals', PosterDecorations::toggled(['fruit'], 'animals'));
        $this->assertSame('animals', PosterDecorations::toggled(['fruit', 'animals'], 'fruit'));
        $this->assertSame('', PosterDecorations::toggled(['fruit'], 'fruit'));
    }

    public function test_motifs_take_turns_between_sets_and_fit_the_places(): void
    {
        $this->assertSame([], PosterDecorations::motifs([], 9));
        $this->assertSame(['cherry', 'cat', 'lemon', 'bird', 'strawberry', 'fish', 'pear'], PosterDecorations::motifs(['fruit', 'animals'], 9));
        $this->assertCount(3, PosterDecorations::motifs(['fruit', 'animals', 'plants', 'sparkles', 'music'], 3));
        $this->assertCount(5, PosterDecorations::motifs(['fruit'], 9));
    }

    public function test_each_set_names_motifs_for_its_behaviours(): void
    {
        foreach (PosterDecorations::all() as $key => $set) {
            $this->assertNotEmpty($set['main'], $key);
            foreach ([...$set['main'], 'peek'] as $behaviour) {
                $this->assertNotEmpty($set['motifs'][$behaviour] ?? [], "$key $behaviour motifs");
                $this->assertGreaterThan(0, $set['size'][$behaviour] ?? 0, "$key $behaviour size");
            }
        }
    }
}
