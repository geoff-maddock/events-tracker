<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The Event Grid page became the "posters" option of the card view switch
 * (#2533). Each of its addresses goes to the list it was a copy of, with the
 * query string kept and ?view=posters added, which the layout's head script
 * reads.
 */
class EventGridRedirectController extends Controller
{
    public function __invoke(Request $request, ?string $path = null): RedirectResponse
    {
        $query = array_merge($request->query(), ['view' => 'posters']);
        $target = '/events'.(null === $path || '' === $path ? '' : '/'.$path);

        return redirect($target.'?'.http_build_query($query), 301);
    }
}
