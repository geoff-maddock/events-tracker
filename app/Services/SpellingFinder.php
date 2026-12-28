<?php

namespace App\Services;

use App\Models\Entity;
use App\Models\Series;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Finds what a misspelled search was probably meant to be: the name, or the
 * words within a name, that is one or two letters away from it (#2620).
 *
 * It reads every name, so it is for a search that found nothing. Only names
 * the user may see are read.
 */
class SpellingFinder
{
    /** A shorter keyword is one letter away from too many words. */
    private const MIN_LENGTH = 5;

    /** From this length two letters may differ instead of one. */
    private const TWO_EDITS_LENGTH = 8;

    /** Longer than any name worth comparing. */
    private const MAX_LENGTH = 80;

    /**
     * The closest spelling, written as it is in the name, or null.
     */
    public function closest(string $keyword, ?User $user): ?string
    {
        $wanted = $this->letters($keyword);
        $length = strlen($wanted);
        if ($length < self::MIN_LENGTH || $length > self::MAX_LENGTH) {
            return null;
        }

        $allowed = $length >= self::TWO_EDITS_LENGTH ? 2 : 1;
        $best = null;
        $bestScore = null;

        $consider = function (string $candidate, string $letters, int $wordsLeftOut) use ($wanted, $length, $allowed, &$best, &$bestScore): void {
            if (abs(strlen($letters) - $length) > $allowed) {
                return;
            }
            $distance = levenshtein($wanted, $letters);
            // the fewest letters apart, then the name with the least besides
            $score = [$distance, $wordsLeftOut];
            if ($distance <= $allowed && ($bestScore === null || $score < $bestScore)) {
                $best = $candidate;
                $bestScore = $score;
            }
        };

        foreach ($this->names($user) as $name) {
            $words = $this->words($name);
            $count = count($words);
            for ($start = 0; $start < $count; $start++) {
                $letters = '';
                for ($end = $start; $end < $count; $end++) {
                    $letters .= $words[$end][1];
                    if (strlen($letters) > $length + $allowed) {
                        break;
                    }
                    $size = $end - $start + 1;
                    $candidate = implode(' ', array_column(array_slice($words, $start, $size), 0));
                    $consider($candidate, $letters, $count - $size);
                }
            }
        }

        // whole aliases only: the search finds an entity by its full alias
        $aliases = Entity::query()
            ->join('alias_entity', 'alias_entity.entity_id', '=', 'entities.id')
            ->join('aliases', 'aliases.id', '=', 'alias_entity.alias_id')
            ->toBase()->distinct()->orderBy('aliases.name')->pluck('aliases.name');
        foreach ($aliases as $alias) {
            $consider($alias, $this->letters($alias), 0);
        }

        return $best;
    }

    /**
     * @return iterable<string>
     */
    private function names(?User $user): iterable
    {
        yield from Entity::query()->toBase()->orderBy('entities.id')->pluck('entities.name');
        yield from Series::query()->visible($user)->toBase()->orderBy('series.id')->pluck('series.name');
        yield from Tag::query()->toBase()->orderBy('tags.id')->pluck('tags.name');
    }

    /**
     * The words of a name, each as written and as its letters alone.
     *
     * @return list<array{string, string}>
     */
    private function words(string $name): array
    {
        $words = [];
        foreach (preg_split('/\s+/', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $letters = $this->letters($word);
            if ($letters !== '') {
                $words[] = [$word, $letters];
            }
        }

        return $words;
    }

    /**
     * Lower case letters and digits only, without accents: levenshtein() compares bytes.
     */
    private function letters(string $text): string
    {
        if (! mb_check_encoding($text, 'ASCII')) {
            $text = Str::ascii($text);
        }

        return preg_replace('/[^a-z0-9]+/', '', strtolower($text)) ?? '';
    }
}
