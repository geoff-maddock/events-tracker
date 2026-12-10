<?php

namespace App\Http\Controllers;

use App\Jobs\DiscoverEntityContacts;
use App\Models\Entity;
use App\Models\OutreachMessage;
use App\Models\Role;
use App\Services\Outreach\OutreachQueue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin pages for entity outreach: who to write to next, how reachable the
 * pages are, what was sent and what needs a follow-up. The app never sends a
 * message; these pages only show who, and log what the admin sent by hand.
 */
class OutreachController extends Controller
{
    protected const PER_PAGE = 50;

    protected const CHANNELS = ['email', 'instagram'];

    /**
     * The log's status filter: one option per status, plus claimed and updated together.
     */
    protected const LOG_STATUSES = [
        'claimed_updated' => [OutreachMessage::STATUS_CLAIMED, OutreachMessage::STATUS_UPDATED],
    ];

    public function __construct(private readonly OutreachQueue $queue)
    {
        $this->middleware(['auth', 'can:admin']);
        parent::__construct();
    }

    /**
     * Unclaimed pages that can be reached, best first, filtered by channel, role or tag.
     */
    public function todo(Request $request): View
    {
        $channel = $request->query('channel');
        $channel = is_string($channel) && in_array($channel, self::CHANNELS, true) ? $channel : null;
        // a repeated parameter (?role[]=x) arrives as an array: ignore it
        $role = $request->query('role');
        $role = is_string($role) ? trim($role) : '';
        $tag = $request->query('tag');
        $tag = is_string($tag) ? trim($tag) : '';

        $entities = $this->queue->todo($channel, $role, $tag)
            ->with(['roles', 'contacts', 'entityStatus'])
            ->paginate(self::PER_PAGE)
            ->appends($request->query());

        return view('outreach.todo-tw', [
            'entities' => $entities,
            'channel' => $channel,
            'role' => $role,
            'tag' => $tag,
            'roles' => Role::query()->orderBy('name')->pluck('name'),
        ]);
    }

    /**
     * How many pages have an email contact, only Instagram, or nothing, with
     * the Instagram-only and nothing lists.
     */
    public function coverage(Request $request): View
    {
        $instagram = $this->queue->instagramOnly()
            ->with('entityStatus')
            ->paginate(self::PER_PAGE, ['*'], 'ig_page')
            ->appends($request->query());

        $nothing = $this->queue->nothing()
            ->with(['entityStatus', 'outreach'])
            ->withCount('links')
            ->paginate(self::PER_PAGE, ['*'], 'nothing_page')
            ->appends($request->query());

        return view('outreach.coverage-tw', [
            'counts' => $this->queue->coverage(),
            'instagram' => $instagram,
            'nothing' => $nothing,
        ]);
    }

    /**
     * Every message logged, newest first, filtered by status and channel.
     * Status and notes are edited per row.
     */
    public function log(Request $request): View
    {
        $channel = $request->query('channel');
        $channel = is_string($channel) && in_array($channel, self::CHANNELS, true) ? $channel : null;

        $status = $request->query('status');
        $status = is_string($status) && (isset(self::LOG_STATUSES[$status]) || in_array($status, OutreachMessage::STATUSES, true)) ? $status : null;
        $statuses = $status === null ? [] : (self::LOG_STATUSES[$status] ?? [$status]);

        $messages = $this->queue->log($statuses, $channel)
            ->with(['entity:id,name,slug', 'template:id,name'])
            ->paginate(self::PER_PAGE)
            ->appends($request->query());

        return view('outreach.log-tw', [
            'messages' => $messages,
            'channel' => $channel,
            'status' => $status,
        ]);
    }

    /**
     * Sent messages with no answer after follow_up_days, oldest first.
     */
    public function followUps(Request $request): View
    {
        $messages = $this->queue->followUps()
            ->with('entity:id,name,slug')
            ->paginate(self::PER_PAGE)
            ->appends($request->query());

        return view('outreach.follow-ups-tw', [
            'messages' => $messages,
        ]);
    }

    /**
     * "Find contacts": queue contact discovery for one page. What it finds
     * waits in the review queue; nothing becomes a contact from here.
     */
    public function discover(Request $request, Entity $entity): RedirectResponse
    {
        abort_unless($this->queue->candidates()->whereKey($entity->id)->exists(), 404);

        DiscoverEntityContacts::dispatch($entity->id, $request->user()?->id);

        flash()->success('Searching', 'Looking for contacts for '.$entity->name.'. Results appear in Review.');

        return back();
    }
}
