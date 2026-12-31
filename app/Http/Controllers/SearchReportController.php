<?php

namespace App\Http\Controllers;

use App\Services\SearchReport;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin page: the most common searches, and the most common that found nothing (#2624).
 */
class SearchReportController extends Controller
{
    /** @var list<int> */
    private const PERIODS = [30, 90, 365];

    public function __construct(private readonly SearchReport $report)
    {
        $this->middleware(['auth', 'can:admin']);
        parent::__construct();
    }

    public function index(Request $request): View
    {
        $days = $request->integer('days');
        if (!in_array($days, self::PERIODS, true)) {
            $days = self::PERIODS[0];
        }

        return view('pages.searches-tw', [
            'days' => $days,
            'periods' => self::PERIODS,
            'totals' => $this->report->totals($days),
            'lists' => [
                'Found nothing' => $this->report->top($days, foundNothing: true),
                'All searches' => $this->report->top($days),
            ],
        ]);
    }
}
