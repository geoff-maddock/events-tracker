<?php

namespace App\Services;

use App\Helpers\BotDetector;
use App\Models\SearchLog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What people search for, and what they don't find (#2624), out of search_logs.
 *
 * Only searches of the search page count: the box also records what has been typed
 * so far, as `source` "api". Searches that differ in case or spacing are one. The
 * report says how many visitors searched for something, never who.
 */
class SearchReport
{
    /** One visitor: their account, or their address when signed out. */
    private const VISITORS = "COUNT(DISTINCT COALESCE(CONCAT('user ', user_id), ip_address))";

    /**
     * The most common searches of the last days, by how many visitors made them, so that
     * one visitor or crawler repeating a search doesn't top the list.
     *
     * @return Collection<int, object{words: string, visitors: int, searches: int, last_at: Carbon}&\stdClass>
     */
    public function top(int $days, bool $foundNothing = false, int $limit = 50): Collection
    {
        return $this->people($days)
            ->when($foundNothing, fn (Builder $query) => $query->where('results_count', 0))
            ->toBase()
            ->selectRaw("REGEXP_REPLACE(query, '[[:space:]]+', '') AS same")
            ->selectRaw('MIN(TRIM(query)) AS words')
            ->selectRaw(self::VISITORS.' AS visitors')
            ->selectRaw('COUNT(*) AS searches')
            ->selectRaw('MAX(created_at) AS last_at')
            ->groupBy('same')
            ->having('same', '!=', '')
            ->orderByDesc('visitors')
            ->orderByDesc('searches')
            ->orderBy('same')
            ->limit($limit)
            ->get()
            ->map(fn (object $row) => (object) [
                'words' => (string) $row->words,
                'visitors' => (int) $row->visitors,
                'searches' => (int) $row->searches,
                'last_at' => Carbon::parse($row->last_at),
            ]);
    }

    /**
     * How many searches the lists are made of, how many of those found nothing, and
     * how many were left out because a crawler says it made them.
     *
     * @return array{searches: int, nothing: int, bots: int}
     */
    public function totals(int $days): array
    {
        $searches = $this->people($days)->count();

        return [
            'searches' => $searches,
            'nothing' => $this->people($days)->where('results_count', 0)->count(),
            'bots' => $this->searches($days)->count() - $searches,
        ];
    }

    /**
     * @return Builder<SearchLog>
     */
    private function searches(int $days): Builder
    {
        return SearchLog::query()->where('source', 'web')->where('created_at', '>=', now()->subDays($days));
    }

    /**
     * Without the crawlers that say what they are. The rest send a browser's user
     * agent and can't be told apart here.
     *
     * @return Builder<SearchLog>
     */
    private function people(int $days): Builder
    {
        $query = $this->searches($days)->where('user_agent', '!=', '');
        foreach (BotDetector::patterns() as $pattern) {
            $query->where('user_agent', 'not like', "%{$pattern}%");
        }

        return $query;
    }
}
