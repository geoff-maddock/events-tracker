<?php

namespace App\Services\Outreach;

use App\Models\Action;
use App\Models\Activity;
use App\Models\Contact;
use App\Models\Entity;
use App\Models\OutreachSuggestion;
use App\Models\User;
use App\Models\Visibility;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * An admin's decision on an address contact discovery found. Accept is the
 * only way a discovered address becomes a contact, and the contact it makes
 * is held from automatic mail.
 */
class SuggestionReviewer
{
    public function __construct(private readonly OutreachQueue $queue)
    {
    }

    /**
     * Make the suggestion a public Email contact on its entity, held from
     * automatic mail. Accepting twice returns the same contact.
     *
     * @throws \DomainException when the suggestion is not pending (rejected, or
     *                           accepted and its contact deleted since)
     * @throws \RuntimeException when there is no Public visibility
     */
    public function accept(OutreachSuggestion $suggestion, User $by): Contact
    {
        $publicId = Visibility::where('name', 'Public')->value('id');
        if ($publicId === null) {
            throw new \RuntimeException('There is no Public visibility to give an accepted outreach contact.');
        }

        return DB::transaction(function () use ($suggestion, $by, $publicId) {
            /** @var OutreachSuggestion $locked */
            $locked = OutreachSuggestion::query()->whereKey($suggestion->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === OutreachSuggestion::STATUS_ACCEPTED && $locked->contact_id !== null) {
                $existing = Contact::find($locked->contact_id);
                if ($existing !== null) {
                    $suggestion->setRawAttributes($locked->getAttributes(), true);

                    return $existing;
                }
            }

            // a rejected suggestion, or an accepted one whose contact was deleted since, stays as it is
            if ($locked->status !== OutreachSuggestion::STATUS_PENDING) {
                throw new \DomainException($locked->status === OutreachSuggestion::STATUS_REJECTED
                    ? 'This address was rejected.'
                    : 'This address was already accepted.');
            }

            /** @var Entity $entity */
            $entity = Entity::query()->findOrFail($locked->entity_id);

            // an address already on the page (added by hand since discovery) is used as is
            /** @var Contact|null $contact */
            $contact = $entity->contacts()->where('contacts.email', $locked->email)->first();

            if ($contact === null) {
                $contact = new Contact([
                    'name' => $entity->name,
                    'email' => $locked->email,
                    'type' => 'Email',
                    'visibility_id' => $publicId,
                ]);
                $contact->auto_mail_hold = true;
                $contact->save();
            }

            $entity->contacts()->syncWithoutDetaching([$contact->id]);

            $locked->forceFill([
                'status' => OutreachSuggestion::STATUS_ACCEPTED,
                'contact_id' => $contact->id,
                'reviewed_by' => $by->id,
                'reviewed_at' => now(),
            ])->save();
            $suggestion->setRawAttributes($locked->getAttributes(), true);

            // Activity::log runs the message through sprintf()
            Activity::log($entity, $by, Action::UPDATE, 'Accepted outreach contact '.str_replace('%', '%%', $locked->email));

            return $contact;
        });
    }

    /**
     * Reject the address for this entity, or with $everywhere for every
     * entity: the flag stops discovery suggesting it again, and the same
     * address waiting on other pages leaves the queue too. An accepted
     * suggestion is left alone.
     */
    public function reject(OutreachSuggestion $suggestion, User $by, bool $everywhere = false): void
    {
        DB::transaction(function () use ($suggestion, $by, $everywhere) {
            /** @var OutreachSuggestion $locked */
            $locked = OutreachSuggestion::query()->whereKey($suggestion->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === OutreachSuggestion::STATUS_ACCEPTED) {
                return;
            }

            $locked->forceFill([
                'status' => OutreachSuggestion::STATUS_REJECTED,
                'rejected_everywhere' => $everywhere || $locked->rejected_everywhere,
                'reviewed_by' => $by->id,
                'reviewed_at' => now(),
            ])->save();
            $suggestion->setRawAttributes($locked->getAttributes(), true);

            if ($everywhere) {
                OutreachSuggestion::query()
                    ->pending()
                    ->where('email', $locked->email)
                    ->whereKeyNot($locked->id)
                    ->update([
                        'status' => OutreachSuggestion::STATUS_REJECTED,
                        'reviewed_by' => $by->id,
                        'reviewed_at' => now(),
                    ]);
            }
        });
    }

    /**
     * Other pages with a suggestion or a contact for the same address.
     *
     * @return Collection<int, Entity>
     */
    public function sharedWith(OutreachSuggestion $suggestion): Collection
    {
        return $this->sharedForPage(collect([$suggestion]))[$suggestion->id] ?? collect();
    }

    /**
     * sharedWith() for a page of suggestions in three queries, keyed by
     * suggestion id. Only Active and Inactive pages are counted and named,
     * as on every outreach page.
     *
     * @param  Collection<int, OutreachSuggestion>  $suggestions
     * @return array<int, Collection<int, Entity>>
     */
    public function sharedForPage(Collection $suggestions): array
    {
        if ($suggestions->isEmpty()) {
            return [];
        }

        $emails = $suggestions->pluck('email')->map(fn ($e) => mb_strtolower((string) $e))->unique()->values()->all();

        // email => entity ids, from suggestions and from contacts (pivot read
        // directly: the entity query below applies the status rules)
        $pairs = OutreachSuggestion::query()
            ->whereIn('email', $emails)
            ->get(['email', 'entity_id'])
            ->map(fn (OutreachSuggestion $s) => [mb_strtolower($s->email), (int) $s->entity_id])
            ->concat(
                DB::table('contacts')
                    ->join('contact_entity', 'contact_entity.contact_id', '=', 'contacts.id')
                    ->whereIn('contacts.email', $emails)
                    ->get(['contacts.email', 'contact_entity.entity_id'])
                    ->map(fn ($row) => [mb_strtolower((string) $row->email), (int) $row->entity_id])
            );

        $entityIdsByEmail = [];
        foreach ($pairs as [$email, $entityId]) {
            $entityIdsByEmail[$email][$entityId] = true;
        }

        $allIds = $pairs->pluck(1)->unique()->values()->all();
        /** @var Collection<int, Entity> $entities */
        $entities = $this->queue->candidates()
            ->whereIn('entities.id', $allIds)
            ->orderBy('entities.name')
            ->get(['entities.id', 'entities.name', 'entities.slug'])
            ->keyBy('id');

        $shared = [];
        foreach ($suggestions as $suggestion) {
            $ids = array_keys($entityIdsByEmail[mb_strtolower($suggestion->email)] ?? []);
            $shared[$suggestion->id] = $entities
                ->only(array_values(array_diff($ids, [(int) $suggestion->entity_id])))
                ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
                ->values();
        }

        return $shared;
    }

    /**
     * Is an address on $others other pages plus this one shared?
     *
     * @param  Collection<int, Entity>  $others
     */
    public function isShared(Collection $others): bool
    {
        return $others->count() + 1 >= (int) config('outreach.shared_address_threshold');
    }
}
