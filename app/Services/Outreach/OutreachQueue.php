<?php

namespace App\Services\Outreach;

use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\OutreachMessage;
use App\Models\OutreachSuggestion;
use Illuminate\Database\Eloquent\Builder;

/**
 * The queries behind the outreach pages: the to-do list, the coverage report,
 * the review queue, the log and the follow-ups.
 */
class OutreachQueue
{
    /**
     * Groups that make a user an admin, as in User::isAdmin().
     */
    private const ADMIN_GROUPS = ['admin', 'super_admin'];

    /**
     * Pages that can be contacted about: Active or Inactive, never Draft or
     * Unlisted, whoever is asking.
     *
     * @return Builder<Entity>
     */
    public function candidates(): Builder
    {
        return Entity::query()->whereIn('entities.entity_status_id', [EntityStatus::ACTIVE, EntityStatus::INACTIVE]);
    }

    /**
     * Pages with no owner who is not an admin (including pages with no owners).
     *
     * @param  Builder<Entity>  $q
     * @return Builder<Entity>
     */
    public function unclaimed(Builder $q): Builder
    {
        return $q->whereDoesntHave('owners', function ($owners) {
            $owners->whereDoesntHave('groups', fn ($groups) => $groups->whereIn('name', self::ADMIN_GROUPS));
        });
    }

    /**
     * @param  Builder<Entity>  $q
     * @return Builder<Entity>
     */
    public function withEmailContact(Builder $q): Builder
    {
        return $q->whereHas('contacts', fn ($c) => $c->whereNotNull('email')->where('email', '!=', ''));
    }

    /**
     * @param  Builder<Entity>  $q
     * @return Builder<Entity>
     */
    public function withoutEmailContact(Builder $q): Builder
    {
        return $q->whereDoesntHave('contacts', fn ($c) => $c->whereNotNull('email')->where('email', '!=', ''));
    }

    /**
     * @param  Builder<Entity>  $q
     * @return Builder<Entity>
     */
    public function hasInstagram(Builder $q): Builder
    {
        return $q->whereNotNull('entities.instagram_username')->where('entities.instagram_username', '!=', '');
    }

    /**
     * Who to write to next: unclaimed, reachable, not declined, not yet written to.
     * A page with only a draft message stays on the list.
     *
     * @param  string|null  $channel  'email', 'instagram' or null for either
     * @return Builder<Entity>
     */
    public function todo(?string $channel = null, ?string $role = null, ?string $tag = null): Builder
    {
        $q = $this->unclaimed($this->candidates());

        $q->where(function ($reach) use ($channel) {
            if ($channel === 'email') {
                $this->withEmailContact($reach);
            } elseif ($channel === 'instagram') {
                $this->hasInstagram($reach);
            } else {
                $this->withEmailContact($reach);
                $reach->orWhere(fn ($ig) => $this->hasInstagram($ig));
            }
        });

        $q->whereDoesntHave('outreach', fn ($o) => $o->whereNotNull('do_not_contact_at'))
            ->whereDoesntHave('outreachMessages', function ($m) {
                /** @var Builder<OutreachMessage> $m */
                $m->notDraft();
            });

        if ($role !== null && trim($role) !== '') {
            $q->whereHas('roles', fn ($r) => $r->whereRaw('LOWER(roles.name) = ?', [mb_strtolower(trim($role))]));
        }

        if ($tag !== null && trim($tag) !== '') {
            $tag = trim($tag);
            $q->whereHas('tags', fn ($t) => $t->where(fn ($w) => $w->where('tags.slug', $tag)->orWhere('tags.name', $tag)));
        }

        return $q->select('entities.*')
            ->withPopularityScore(config('outreach.popularity_range'))
            ->orderByRaw('entities.entity_status_id = ? DESC', [EntityStatus::ACTIVE])
            ->orderByDesc('popularity_score')
            ->orderBy('entities.name');
    }

    /**
     * Candidates with no email contact but an Instagram account, by name.
     *
     * @return Builder<Entity>
     */
    public function instagramOnly(): Builder
    {
        return $this->hasInstagram($this->withoutEmailContact($this->candidates()))->orderBy('entities.name');
    }

    /**
     * Candidates with no email contact and no Instagram account, by name.
     *
     * @return Builder<Entity>
     */
    public function nothing(): Builder
    {
        $q = $this->withoutEmailContact($this->candidates());

        return $q->where(fn ($w) => $w->whereNull('entities.instagram_username')->orWhere('entities.instagram_username', ''))
            ->orderBy('entities.name');
    }

    /**
     * Pending suggestions on pages that can be contacted (never Draft or Unlisted):
     * the review queue and its tab count.
     *
     * @return Builder<OutreachSuggestion>
     */
    public function reviewable(): Builder
    {
        return OutreachSuggestion::query()
            ->pending()
            ->whereIn('outreach_suggestions.entity_id', $this->candidates()->select('entities.id'));
    }

    /**
     * Messages to pages that can be contacted, newest first, drafts included.
     *
     * @param  list<string>  $statuses  empty for any
     * @return Builder<OutreachMessage>
     */
    public function log(array $statuses = [], ?string $channel = null): Builder
    {
        $q = OutreachMessage::query()
            ->whereIn('outreach_messages.entity_id', $this->candidates()->select('entities.id'));

        if ($statuses !== []) {
            $q->whereIn('outreach_messages.status', $statuses);
        }
        if ($channel !== null) {
            $q->where('outreach_messages.channel', $channel);
        }

        return $q->orderByRaw('COALESCE(outreach_messages.sent_at, outreach_messages.created_at) DESC')
            ->orderByDesc('outreach_messages.id');
    }

    /**
     * Sent messages with no answer after follow_up_days, to unclaimed pages that
     * can be contacted and have not declined, with no later message to the same page;
     * oldest first.
     *
     * @return Builder<OutreachMessage>
     */
    public function followUps(): Builder
    {
        $before = now()->subDays((int) config('outreach.follow_up_days'));

        return OutreachMessage::query()
            ->select('outreach_messages.*')
            ->where('outreach_messages.status', OutreachMessage::STATUS_SENT)
            ->where('outreach_messages.sent_at', '<', $before)
            // as on the to-do list: a page someone has claimed since needs no follow-up
            ->whereIn('outreach_messages.entity_id', $this->unclaimed($this->candidates())->select('entities.id'))
            ->whereNotExists(function ($dnc) {
                $dnc->selectRaw('1')->from('entity_outreach')
                    ->whereColumn('entity_outreach.entity_id', 'outreach_messages.entity_id')
                    ->whereNotNull('entity_outreach.do_not_contact_at');
            })
            ->whereNotExists(function ($later) {
                $later->selectRaw('1')->from('outreach_messages as later')
                    ->whereColumn('later.entity_id', 'outreach_messages.entity_id')
                    ->where('later.status', '!=', OutreachMessage::STATUS_DRAFT)
                    ->where(function ($w) {
                        $w->whereColumn('later.sent_at', '>', 'outreach_messages.sent_at')
                            ->orWhere(function ($same) {
                                $same->whereColumn('later.sent_at', 'outreach_messages.sent_at')
                                    ->whereColumn('later.id', '>', 'outreach_messages.id');
                            });
                    });
            })
            ->orderBy('outreach_messages.sent_at')
            ->orderBy('outreach_messages.id');
    }

    /**
     * How reachable the candidate pages are.
     *
     * @return array{total: int, with_email: int, instagram_only: int, nothing: int, nothing_unchecked_links: int, nothing_checked_none: int, nothing_no_links: int}
     */
    public function coverage(): array
    {
        $checked = fn ($o) => $o->whereNotNull('discovery_checked_at');

        return [
            'total' => $this->candidates()->count(),
            'with_email' => $this->withEmailContact($this->candidates())->count(),
            'instagram_only' => $this->instagramOnly()->count(),
            'nothing' => $this->nothing()->count(),
            'nothing_unchecked_links' => $this->nothing()->has('links')->whereDoesntHave('outreach', $checked)->count(),
            'nothing_checked_none' => $this->nothing()->has('links')->whereHas('outreach', $checked)->count(),
            'nothing_no_links' => $this->nothing()->doesntHave('links')->count(),
        ];
    }
}
