<?php

namespace App\Services\Outreach;

use App\Mail\EntityClaimSubmitted;
use App\Models\Action;
use App\Models\Activity;
use App\Models\Entity;
use App\Models\EntityClaim;
use App\Models\OutreachMessage;
use App\Models\Scopes\UnlistedEntityScope;
use App\Models\User;
use App\Services\BestEffortMailer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Personal claim links (/claim/{token}). Opening a link changes nothing, so a
 * mail scanner or link preview can't use it up; confirming it files a pending
 * claim in the normal approval queue and uses the token. Nothing here hands a
 * page over: that is still the admin's Approve.
 */
class OutreachClaims
{
    public const SESSION_KEY = 'outreach_claim_token';

    public function __construct(
        private readonly MessageStatus $status,
        private readonly BestEffortMailer $mailer,
    ) {
    }

    /**
     * The message a token belongs to, while the link still works: not used,
     * not expired, and its page still public.
     */
    public function find(string $token): ?OutreachMessage
    {
        $message = $this->lookup($token);

        if (null === $message
            || null !== $message->claim_used_at
            || null === $message->claim_expires_at
            || !$message->claim_expires_at->isFuture()) {
            return null;
        }

        return null === $this->guestEntity($message->entity_id) ? null : $message;
    }

    /**
     * The page a token was for, even once the link is used or expired (to
     * point at the normal claim form); null when the page is gone or unlisted.
     */
    public function entityFor(string $token): ?Entity
    {
        $message = $this->lookup($token);

        return null === $message ? null : $this->guestEntity($message->entity_id);
    }

    /**
     * File the pending claim and use up the token.
     *
     * @throws ClaimLinkUsedException when another request used the link first
     */
    public function confirm(OutreachMessage $message, User $user): EntityClaim
    {
        $claim = DB::transaction(function () use ($message, $user) {
            /** @var OutreachMessage $locked */
            $locked = OutreachMessage::query()->whereKey($message->id)->lockForUpdate()->firstOrFail();

            // two confirms of a forwarded link: the second waits for the lock, then finds it used
            if (null !== $locked->claim_used_at || !$locked->claim_expires_at?->isFuture()) {
                throw new ClaimLinkUsedException('This claim link is no longer valid.');
            }

            $claim = new EntityClaim([
                'entity_id' => $locked->entity_id,
                'user_id' => $user->id,
                'message' => sprintf(
                    'Via the outreach link sent to %s on %s.',
                    $locked->address,
                    ($locked->sent_at ?? $locked->created_at ?? now())->format('Y-m-d')
                ),
            ]);
            $claim->outreach_message_id = $locked->id;
            $claim->save();

            $locked->claim_used_at = now();
            $locked->save();

            // the app saw this, not an admin: the mail hold stays until a human answers.
            // A message already past waiting (declined, claimed, updated) keeps its status,
            // so a decline's record isn't lost; the claim is still filed for review.
            if (in_array($locked->status, [OutreachMessage::STATUS_DRAFT, OutreachMessage::STATUS_SENT, OutreachMessage::STATUS_NO_RESPONSE], true)) {
                $this->status->set($locked, OutreachMessage::STATUS_REPLIED, $user, byHand: false);
            }

            $message->setRawAttributes($locked->getAttributes(), true);

            return $claim;
        });

        /** @var Entity $entity */
        $entity = Entity::withUnlisted()->findOrFail($claim->entity_id);
        Activity::log($entity, $user, Action::UPDATE, 'Requested ownership (claim #'.$claim->id.', via outreach link)');

        $admin = config('app.admin');
        if ($admin) {
            $this->mailer->send((string) $admin, new EntityClaimSubmitted($claim), ['entity_claim_id' => $claim->id]);
        }

        return $claim;
    }

    /**
     * After sign-in, registration or verification: back to the claim page when
     * the session holds a token that still works.
     */
    public function redirectAfterAuth(Request $request): ?RedirectResponse
    {
        if (!$request->hasSession()) {
            return null;
        }

        $token = $request->session()->get(self::SESSION_KEY);

        if (!is_string($token) || null === $this->find($token)) {
            return null;
        }

        return redirect()->route('outreach.claim.show', $token);
    }

    private function lookup(string $token): ?OutreachMessage
    {
        if (1 !== preg_match('/^[A-Za-z0-9]{40}$/', $token)) {
            return null;
        }

        // unique index on claim_token; MySQL's collation compares case-insensitively,
        // so the exact match is checked again on the row
        $message = OutreachMessage::query()->where('claim_token', $token)->first();

        return null !== $message && hash_equals((string) $message->claim_token, $token) ? $message : null;
    }

    /**
     * The page as a guest sees it, whoever is signed in: an admin trying the
     * link must get the same answer the recipient would. The Unlisted scope
     * decides by the signed-in user, so it is swapped for its guest condition.
     */
    private function guestEntity(int $entityId): ?Entity
    {
        /** @var Builder<Entity> $query */
        $query = Entity::query()->withoutGlobalScope(UnlistedEntityScope::class);

        return UnlistedEntityScope::applyForGuest($query)->find($entityId);
    }
}
