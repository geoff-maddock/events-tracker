<?php

namespace App\Http\Controllers\Concerns;

use App\Filters\QueryFilter;
use App\Http\Response\ResultSet\ListResultSet;
use App\Http\ResultBuilder\ListEntityResultBuilder;
use App\Services\SessionStore\ListParameterSessionStore;
use Illuminate\Database\Eloquent\Builder;

/**
 * The scaffold every filterable, sortable list page shares (#2406): point the
 * session store at the list, run the request through the list builder, then
 * save the session and hand the view its list controls.
 *
 * A list action is startList(), its own query tail (eager loads, paginate),
 * then finishList() for the view data.
 */
trait BuildsListPages
{
    /**
     * The select options for the filter form, as view data.
     *
     * @return array<string, mixed>
     */
    abstract protected function getFilterOptions(): array;

    /**
     * limitOptions, sortOptions and directionOptions, as view data.
     *
     * @return array<string, mixed>
     */
    abstract protected function getListControlOptions(): array;

    /**
     * Start a list page. The filtered, sorted query is $listResultSet->getList().
     *
     * @param string $baseIndex session key shared by a model's lists (e.g. "internal_series")
     * @param string $keyPrefix session key of this list's own filters and sort
     * @param string $indexUrl where the model's "index" tab points
     * @param array<string, string> $defaultSort
     * @param array<string, mixed> $defaultFilters
     * @param array<string, mixed> $fieldDefaults defaults kept field by field: each applies until the user's filters name that field
     * @param array<string, mixed> $parentFilter filters the page itself imposes (e.g. its tag)
     * @param null|array<int, string> $allowedSortFields when given, any other sort falls back to the default
     * @param array<string, string> $sortAliases sort names the request may use => the column sorted on
     * @param array<string, \Closure> $computedSorts sort fields added to the query only when sorted by, as field => fn (Builder $query)
     */
    protected function startList(
        ListParameterSessionStore $listParamSessionStore,
        ListEntityResultBuilder $listEntityResultBuilder,
        string $baseIndex,
        string $keyPrefix,
        string $indexUrl,
        QueryFilter $filter,
        Builder $baseQuery,
        array $defaultSort,
        array $defaultFilters = [],
        array $parentFilter = [],
        ?array $allowedSortFields = null,
        ?int $defaultLimit = null,
        array $sortAliases = [],
        array $computedSorts = [],
        array $fieldDefaults = [],
    ): ListResultSet {
        $this->useList($listParamSessionStore, $baseIndex, $keyPrefix);
        $listParamSessionStore->setIndexTab($indexUrl);

        $listEntityResultBuilder
            ->setFilter($filter)
            ->setQueryBuilder($baseQuery)
            ->setDefaultFilters($defaultFilters)
            ->setFieldDefaults($fieldDefaults)
            ->setParentFilter($parentFilter)
            ->setDefaultSort($defaultSort);
        if ($allowedSortFields !== null) {
            $listEntityResultBuilder->setAllowedSortFields($allowedSortFields);
        }
        if ($defaultLimit !== null) {
            $listEntityResultBuilder->setDefaultLimit($defaultLimit);
        }
        if ($sortAliases !== []) {
            $listEntityResultBuilder->setSortAliases($sortAliases);
        }
        if ($computedSorts !== []) {
            $listEntityResultBuilder->setComputedSorts($computedSorts);
        }

        return $listEntityResultBuilder->listResultSetFactory();
    }

    /**
     * Save the list's session state and return the view data every list view
     * reads, plus $extra.
     *
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    protected function finishList(
        ListParameterSessionStore $listParamSessionStore,
        ListResultSet $listResultSet,
        bool $rememberSort = false,
        array $extra = [],
    ): array {
        if ($rememberSort) {
            // persist resolved sort values so subsequent requests (e.g. the filter form) don't revert to a different default
            $listParamSessionStore->setSortDirection($listResultSet->getSortDirection());
            $listParamSessionStore->setSortFieldName($listResultSet->getSort());
        }

        $listParamSessionStore->save();

        // whether the "filters active" state shows: anything other than the list's defaults
        $hasFilter = $listResultSet->getFilters() != $listResultSet->getDefaultFilters() || $listResultSet->getIsEmptyFilter();

        return array_merge(
            [
                'limit' => $listResultSet->getLimit(),
                'sort' => $listResultSet->getSort(),
                'direction' => $listResultSet->getSortDirection(),
                'hasFilter' => $hasFilter,
                'filters' => $listResultSet->getFilters(),
                'listState' => $this->listState($listResultSet),
            ],
            $this->getFilterOptions(),
            $this->getListControlOptions(),
            // last, so a caller's value always wins
            $extra
        );
    }

    /**
     * A short mark of what the list shows and in what order. A page link carries
     * only ?page=, the rest is in the session, so a list that loads its next page
     * on scroll compares this to notice that another tab changed it (#2592).
     */
    private function listState(ListResultSet $listResultSet): string
    {
        return substr(md5(serialize([
            $listResultSet->getFilters(),
            $listResultSet->getIsEmptyFilter(),
            $listResultSet->getSort(),
            $listResultSet->getSortDirection(),
            $listResultSet->getLimit(),
        ])), 0, 12);
    }

    /**
     * Forget a list's rows-per-page and sort, and with $filters its filters too.
     * The reset links name the list in ?key=.
     */
    protected function clearList(
        ListParameterSessionStore $listParamSessionStore,
        string $baseIndex,
        string $keyPrefix,
        bool $filters,
    ): void {
        $this->useList($listParamSessionStore, $baseIndex, $keyPrefix);

        if ($filters) {
            $listParamSessionStore->clearFilter();
        }
        $listParamSessionStore->clearSort();
    }

    /**
     * Point the session store at a list. startList() and clearList() do this
     * themselves; call it first only to read the list's saved state before
     * starting it.
     */
    protected function useList(ListParameterSessionStore $listParamSessionStore, string $baseIndex, string $keyPrefix): void
    {
        $listParamSessionStore->setBaseIndex($baseIndex);
        $listParamSessionStore->setKeyPrefix($keyPrefix);
    }
}
