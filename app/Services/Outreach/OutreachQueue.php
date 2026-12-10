<?php

namespace App\Services\Outreach;

use App\Models\Entity;
use App\Models\EntityStatus;
use App\Models\OutreachMessage;
use Illuminate\Database\Eloquent\Builder;

/**
 * The queries behind the outreach to-do list and the coverage report.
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
