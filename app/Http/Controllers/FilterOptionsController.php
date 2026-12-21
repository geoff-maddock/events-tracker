<?php

namespace App\Http\Controllers;

use App\Services\OptionLists;
use Illuminate\Http\JsonResponse;

/**
 * The options of one long filter dropdown, fetched when it is first opened
 * (#2593) so list pages don't carry thousands of them. <x-ui.select-field>
 * names the list in its "load" attribute.
 *
 * Rows are [value, label] pairs: an object keyed by value would lose the order
 * for numeric names. There is no users list, which would hand out every
 * member's name.
 */
class FilterOptionsController extends Controller
{
    public function __invoke(string $list, string $by): JsonResponse
    {
        $options = match ($list.'/'.$by) {
            'tags/slug' => OptionLists::tags('slug'),
            'venues/slug' => OptionLists::venues('slug'),
            'venues/name' => OptionLists::venues('name'),
            'promoters/slug' => OptionLists::promoters('slug'),
            'entities/slug' => OptionLists::entities('slug'),
            'entities/name' => OptionLists::entities('name'),
            'series/slug' => OptionLists::publicSeries(),
            default => abort(404),
        };

        $rows = [];
        foreach ($options as $value => $label) {
            $rows[] = [(string) $value, $label];
        }

        // private: an admin's lists have unlisted entities in them
        return response()->json($rows)->header('Cache-Control', 'private, max-age=60');
    }
}
