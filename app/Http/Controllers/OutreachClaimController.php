<?php

namespace App\Http\Controllers;

use App\Models\Entity;
use App\Models\EntityClaim;
use App\Models\OutreachMessage;
use App\Models\User;
use App\Services\Outreach\ClaimLinkUsedException;
use App\Services\Outreach\OutreachClaims;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The page a personal claim link opens (/claim/{token}). Opening it only
 * reads; the POST files a pending claim for an admin to approve.
 */
class OutreachClaimController extends Controller
{
    public function __construct(private readonly OutreachClaims $claims)
    {
        parent::__construct();
    }

    public function show(Request $request, string $token): View|RedirectResponse
    {
        $message = $this->claims->find($token);

        if (null === $message) {
            return $this->invalid($token);
        }

        /** @var Entity $entity */
        $entity = $this->entityOf($message);
        /** @var User|null $user */
        $user = $request->user();

        if (null === $user) {
            // kept for the trip through sign up or log in, and back here after
            $request->session()->put(OutreachClaims::SESSION_KEY, $token);
            $request->session()->put('url.intended', url()->current());

            return view('outreach.claim.show-tw', ['entity' => $entity, 'token' => $token, 'state' => 'guest']);
        }

        if ($already = $this->alreadyDone($entity, $user)) {
            return $already;
        }

        if (!$user->hasVerifiedEmail()) {
            $request->session()->put(OutreachClaims::SESSION_KEY, $token);

            return view('outreach.claim.show-tw', ['entity' => $entity, 'token' => $token, 'state' => 'unverified']);
        }

        return view('outreach.claim.show-tw', ['entity' => $entity, 'token' => $token, 'state' => 'confirm']);
    }

    public function confirm(Request $request, string $token): RedirectResponse
    {
        $message = $this->claims->find($token);

        if (null === $message) {
            return redirect()->route('outreach.claim.show', $token);
        }

        $entity = $this->entityOf($message);
        /** @var User $user */
        $user = $request->user();

        if ($already = $this->alreadyDone($entity, $user)) {
            return $already;
        }

        try {
            $this->claims->confirm($message, $user);
        } catch (ClaimLinkUsedException) {
            return redirect()->route('outreach.claim.show', $token);
        }

        $request->session()->forget(OutreachClaims::SESSION_KEY);

        flash()->success('Request sent', "Thanks — your request was sent. You'll get an email when it's approved.");

        return redirect()->route('entities.show', $entity);
    }

    private function invalid(string $token): View
    {
        return view('outreach.claim.invalid-tw', ['entity' => $this->claims->entityFor($token)]);
    }

    /**
     * The same answers the normal claim form gives an owner or a repeat claim;
     * the token is left as it is.
     */
    private function alreadyDone(Entity $entity, User $user): ?RedirectResponse
    {
        if ($entity->isOwnedBy($user)) {
            flash()->success('Already yours', 'You already own this page.');

            return redirect()->route('entities.show', $entity);
        }

        $pending = EntityClaim::pending()
            ->where('entity_id', $entity->id)
            ->where('user_id', $user->id)
            ->exists();

        if ($pending) {
            flash()->error('Already requested', 'You already have a pending claim for this page.');

            return redirect()->route('entities.claim.create', $entity);
        }

        return null;
    }

    /**
     * find() has checked the page is public, so the guest lookup can't miss.
     */
    private function entityOf(OutreachMessage $message): Entity
    {
        return $this->claims->entityFor((string) $message->claim_token)
            ?? abort(404);
    }
}
