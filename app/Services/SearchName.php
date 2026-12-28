<?php

namespace App\Services;

use Illuminate\Contracts\Database\Query\Builder;

/**
 * Compares a search keyword with names, ignoring case, punctuation and
 * spacing: "mr. small's" is "Mr. Smalls" and "bottle rocket" is "Bottlerocket"
 * (#2620). The comparison is a regular expression run by MySQL, so it reads
 * the names of the whole table; give it the short ones (names), never the
 * descriptions, which have a FULLTEXT index.
 */
class SearchName
{
    /** Longer than any name worth matching this way; the pattern grows with it. */
    private const MAX_LENGTH = 80;

    private const SEPARATOR = '[^\p{L}\p{N}]';

    /**
     * The keyword's letters and digits, with anything else allowed between
     * them. Null when it has none ("!!!") or is too long.
     */
    private readonly ?string $pattern;

    public function __construct(private readonly string $keyword)
    {
        preg_match_all('/[\p{L}\p{N}]/u', $keyword, $matches);
        $characters = $matches[0];

        $this->pattern = $characters === [] || count($characters) > self::MAX_LENGTH
            ? null
            : implode(self::SEPARATOR.'*', $characters);
    }

    /**
     * Keep the rows whose name is the keyword.
     *
     * @template T of Builder
     * @param  T  $query
     * @return T
     */
    public function whereEquals(Builder $query, string $column): Builder
    {
        return $query->whereRaw(...$this->equals($column));
    }

    /**
     * Keep the rows with the keyword in their name, from the start of a word.
     *
     * @template T of Builder
     * @param  T  $query
     * @return T
     */
    public function whereContains(Builder $query, string $column): Builder
    {
        return $this->pattern === null
            ? $query->whereRaw("$column LIKE ?", [$this->like('%', '%')])
            : $query->whereRaw("$column REGEXP ?", [$this->contained()]);
    }

    /**
     * Order by how well the name matches: the keyword itself, one of the given
     * ids (found by an alias), starts with it, contains it, then the rest.
     *
     * @template T of Builder
     * @param  T  $query
     * @param  list<int>  $aliasIds
     * @return T
     */
    public function orderByMatch(Builder $query, string $table, array $aliasIds = []): Builder
    {
        $column = "$table.name";
        [$equals, $bindings] = $this->equals($column);

        $sql = "CASE WHEN $equals THEN 0";
        if ($aliasIds !== []) {
            $sql .= " WHEN $table.id IN (".implode(',', array_map('intval', $aliasIds)).') THEN 1';
        }

        // LIKE as well as the pattern: it treats é as e
        $steps = [
            [2, $this->like('', '%'), '^'.self::SEPARATOR.'*'.$this->pattern],
            [3, $this->like('%', '%'), $this->contained()],
        ];
        foreach ($steps as [$rank, $like, $pattern]) {
            $sql .= " WHEN $column LIKE ?";
            $bindings[] = $like;
            if ($this->pattern !== null) {
                $sql .= " OR $column REGEXP ?";
                $bindings[] = $pattern;
            }
            $sql .= " THEN $rank";
        }

        return $query->orderByRaw("$sql ELSE 4 END ASC", $bindings);
    }

    /**
     * @return array{string, list<string>}
     */
    private function equals(string $column): array
    {
        return $this->pattern === null
            ? ["$column = ?", [$this->keyword]]
            : ["($column = ? OR $column REGEXP ?)", [
                $this->keyword,
                '^'.self::SEPARATOR.'*'.$this->pattern.self::SEPARATOR.'*$',
            ]];
    }

    private function contained(): string
    {
        return '(^|'.self::SEPARATOR.')'.$this->pattern;
    }

    private function like(string $before, string $after): string
    {
        return $before.addcslashes($this->keyword, '%_\\').$after;
    }
}
