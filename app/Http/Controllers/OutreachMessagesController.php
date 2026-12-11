<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Entity;
use App\Models\OutreachMessage;
use App\Models\OutreachTemplate;
use App\Services\Outreach\MessageComposer;
use App\Services\Outreach\MessageStatus;
use App\Services\Outreach\OutreachMailer;
use App\Services\Outreach\OutreachSendRefused;
use App\Services\Outreach\OutreachQueue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The send helper: the page for writing to one entity. It fills a template,
 * offers a mailto: link or a copy-and-open-Instagram button, and logs the
 * message. An email draft can be sent from the app with the Send button
 * (OutreachMailer, one draft per click); otherwise the admin sends it from their
 * own mail app or Instagram and then clicks "I sent it".
 */
class OutreachMessagesController extends Controller
{
    public function __construct(
        private readonly MessageComposer $composer,
        private readonly OutreachQueue $queue,
        private readonly MessageStatus $status,
        private readonly OutreachMailer $mailer,
    ) {
        $this->middleware(['auth', 'can:admin']);
        parent::__construct();
    }

    public function show(Request $request, Entity $entity): View
    {
        $this->guard($entity);

        $entity->load(['roles', 'entityStatus', 'outreach']);
        $channels = $this->composer->channels($entity);

        $messages = $entity->outreachMessages()
            ->with('template')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $followUpOf = null;
        $followUpId = $request->query('follow_up_of');
        if (is_string($followUpId) && ctype_digit($followUpId)) {
            $followUpOf = $messages->firstWhere('id', (int) $followUpId);
        }

        $current = $this->pickChannel($channels, $request, $followUpOf);

        $templates = $current
            ? OutreachTemplate::query()->forChannel($current['channel'])->orderBy('sort')->orderBy('id')->get()
            : collect();
        $template = $this->pickTemplate($templates, $request, $followUpOf !== null);

        // The claim link's place is held by a marker made for this form: the token only
        // exists once the message is prepared, and a page's name that happens to
        // contain "{{claim_link}}" must not be mistaken for it.
        $marker = '[claim link '.Str::random(12).']';
        $subject = '';
        $body = '';
        if ($current && $template) {
            $contact = $current['contact_id'] ? Contact::find($current['contact_id']) : null;
            $subject = $this->composer->render((string) $template->subject, $entity, $request->user(), $contact, $marker);
            $body = $this->composer->render($template->body, $entity, $request->user(), $contact, $marker);
        }

        $draft = $messages->firstWhere('status', OutreachMessage::STATUS_DRAFT);

        return view('outreach.entity-tw', [
            'entity' => $entity,
            'channels' => $channels,
            'current' => $current,
            'templates' => $templates,
            'template' => $template,
            'subject' => $subject,
            'body' => $body,
            'claimMarker' => $marker,
            'messages' => $messages,
            'lastSent' => $messages
                ->filter(fn (OutreachMessage $m) => $m->status !== OutreachMessage::STATUS_DRAFT)
                ->sortByDesc(fn (OutreachMessage $m) => ($m->sent_at ?? $m->created_at)?->getTimestamp())
                ->first(),
            'followUpOf' => $followUpOf,
            'draft' => $draft,
            'ready' => $draft ? $this->ready($draft) : null,
            'canSend' => $draft?->channel === OutreachMessage::CHANNEL_EMAIL && $this->mailer->configured(),
            'doNotContact' => $entity->outreach?->do_not_contact_at !== null,
            'claimUrl' => $draft?->claim_token ? $this->composer->claimUrl($draft->claim_token) : null,
        ]);
    }

    public function store(Request $request, Entity $entity): RedirectResponse
    {
        $this->guard($entity);

        $data = $request->validate([
            'channel' => ['required', 'string', Rule::in([OutreachMessage::CHANNEL_EMAIL, OutreachMessage::CHANNEL_INSTAGRAM])],
            'address' => ['required', 'string', 'max:255'],
            'outreach_template_id' => ['nullable', 'integer', Rule::exists('outreach_templates', 'id')->where('channel', (string) $request->input('channel'))],
            'subject' => ['nullable', 'string', 'max:255', 'required_if:channel,email'],
            'body' => ['required', 'string', 'max:20000'],
            'include_claim_link' => ['nullable', 'boolean'],
            'claim_marker' => ['nullable', 'string', 'regex:/^\[claim link [A-Za-z0-9]{12}\]$/'],
            'again' => ['nullable', 'boolean'],
            'follow_up_of_id' => ['nullable', 'integer', Rule::exists('outreach_messages', 'id')->where('entity_id', $entity->id)->whereNot('status', OutreachMessage::STATUS_DRAFT)],
        ], [
            'follow_up_of_id.exists' => 'That earlier message is not one to this page.',
            'outreach_template_id.exists' => 'That template is not one for this channel.',
        ]);

        if ($entity->outreach()->whereNotNull('do_not_contact_at')->exists()) {
            throw ValidationException::withMessages(['do_not_contact' => $entity->name.' asked not to be contacted.']);
        }

        $match = collect($this->composer->channels($entity))
            ->first(fn (array $c) => $c['channel'] === $data['channel'] && $c['address'] === $data['address']);
        if ($match === null) {
            throw ValidationException::withMessages(['address' => 'Pick one of this page\'s own addresses.']);
        }

        $last = $entity->outreachMessages()->notDraft()->orderByDesc('sent_at')->orderByDesc('id')->first();
        if ($last && ! $request->boolean('again')) {
            $date = ($last->sent_at ?? $last->created_at)?->format('j M Y');
            throw ValidationException::withMessages([
                'again' => 'You already wrote to '.$entity->name.' on '.$date.'. Tick the box to write again.',
            ]);
        }

        $token = null;
        $claimUrl = '';
        if ($request->boolean('include_claim_link')) {
            $token = Str::random(40);
            $claimUrl = $this->composer->claimUrl($token);
        }
        // only this form's marker is replaced; "{{claim_link}}" in the text (a page's name) stays as written
        $marker = $data['claim_marker'] ?? null;
        $fill = fn (?string $text) => $text === null || $marker === null ? $text : str_replace($marker, $claimUrl, $text);

        $isEmail = $data['channel'] === OutreachMessage::CHANNEL_EMAIL;

        DB::transaction(function () use ($entity, $match, $data, $isEmail, $fill, $token, $request) {
            // one draft per page: an earlier one (and its claim token) is replaced
            $entity->outreachMessages()->where('status', OutreachMessage::STATUS_DRAFT)->delete();

            OutreachMessage::create([
                'entity_id' => $entity->id,
                'channel' => $match['channel'],
                'address' => $match['address'],
                'contact_id' => $match['contact_id'],
                'outreach_template_id' => $data['outreach_template_id'] ?? null,
                'subject' => $isEmail ? $fill($data['subject'] ?? null) : null,
                'body' => (string) $fill($data['body']),
                'status' => OutreachMessage::STATUS_DRAFT,
                'follow_up_of_id' => $data['follow_up_of_id'] ?? null,
                'claim_token' => $token,
                'claim_expires_at' => $token ? now()->addDays((int) config('outreach.claim_link_days')) : null,
                'created_by' => $request->user()?->id,
            ]);
        });

        flash()->success('Ready to send', 'Send it from your '.($isEmail ? 'mail app' : 'Instagram').', then click "I sent it".');

        return redirect()->route('outreach.entities.show', ['entity' => $entity->slug]);
    }

    public function sent(OutreachMessage $message): RedirectResponse
    {
        if ($message->status === OutreachMessage::STATUS_DRAFT) {
            $message->update([
                'status' => OutreachMessage::STATUS_SENT,
                'sent_at' => now(),
                'sent_via' => OutreachMessage::SENT_VIA_MANUAL,
                'status_changed_at' => now(),
            ]);
            flash()->success('Logged', 'Marked as sent to '.$message->address.'.');
        } else {
            flash()->message('Already logged', 'That message was already marked as '.str_replace('_', ' ', $message->status).'.');
        }

        return $this->backToEntity($message);
    }

    /** The Send button: mails one email draft from the app and logs it as sent. */
    public function send(OutreachMessage $message): RedirectResponse
    {
        try {
            $this->mailer->send($message);
        } catch (OutreachSendRefused $e) {
            flash()->error('Not sent', $e->getMessage());

            return $this->backToEntity($message);
        }

        flash()->success('Sent', 'Sent to '.$message->address.' and logged.');

        return $this->backToEntity($message);
    }

    public function destroy(OutreachMessage $message): RedirectResponse
    {
        abort_unless($message->status === OutreachMessage::STATUS_DRAFT, 422, 'Only a draft can be discarded.');

        $message->delete();
        flash()->success('Discarded', 'The draft was discarded.');

        return $this->backToEntity($message);
    }

    /**
     * The log's per-row form: set a logged message's status and notes. The
     * status does what it means for the page (MessageStatus).
     */
    public function update(Request $request, OutreachMessage $message): RedirectResponse
    {
        abort_unless($this->queue->candidates()->whereKey($message->entity_id)->exists(), 404);
        abort_if($message->status === OutreachMessage::STATUS_DRAFT, 422, 'A draft is sent or discarded from the send helper.');

        $data = $request->validate([
            'status' => ['required', 'string', Rule::in(array_values(array_diff(OutreachMessage::STATUSES, [OutreachMessage::STATUS_DRAFT])))],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $message, $data) {
            // the follow-up page's quick buttons send a status alone and leave the notes as they are
            if ($request->has('notes') && $message->notes !== ($data['notes'] ?? null)) {
                $message->notes = $data['notes'] ?? null;
                $message->save();
            }

            $this->status->set($message, $data['status'], $request->user(), true);
        });

        flash()->success('Saved', 'The message to '.$message->address.' is marked '.str_replace('_', ' ', $data['status']).'.');

        return back();
    }

    /**
     * Lift a page's do-not-contact. An address opted out by the decline stays opted out.
     */
    public function allowContact(Entity $entity): RedirectResponse
    {
        $this->guard($entity);

        $entity->outreach()->update(['do_not_contact_at' => null, 'do_not_contact_note' => null]);

        flash()->success('Contact allowed', $entity->name.' can be written to again. An email address that opted out stays opted out.');

        return redirect()->route('outreach.entities.show', ['entity' => $entity->slug]);
    }

    /**
     * Draft and Unlisted pages never appear on an outreach page, even for admins.
     */
    private function guard(Entity $entity): void
    {
        abort_unless($this->queue->candidates()->whereKey($entity->id)->exists(), 404);
    }

    private function backToEntity(OutreachMessage $message): RedirectResponse
    {
        // a page that has since become Draft or Unlisted has no send helper page to go back to
        $slug = $this->queue->candidates()->whereKey($message->entity_id)->value('slug');

        return $slug
            ? redirect()->route('outreach.entities.show', ['entity' => $slug])
            : redirect()->route('outreach.todo');
    }

    /**
     * The channel shown: the one asked for, else the one being followed up,
     * else the first.
     *
     * @param  list<array{channel: string, address: string, contact_id: int|null, label: string}>  $channels
     * @return array{channel: string, address: string, contact_id: int|null, label: string}|null
     */
    private function pickChannel(array $channels, Request $request, ?OutreachMessage $followUpOf): ?array
    {
        $find = fn ($channel, $address) => collect($channels)
            ->first(fn (array $c) => $c['channel'] === $channel && $c['address'] === $address);

        return $find($request->query('channel'), $request->query('address'))
            ?? ($followUpOf ? $find($followUpOf->channel, $followUpOf->address) : null)
            ?? ($channels[0] ?? null);
    }

    /**
     * The template shown: the one asked for, else the first follow-up when
     * following up, else the first first-contact template.
     *
     * @param  Collection<int, OutreachTemplate>  $templates
     */
    private function pickTemplate(Collection $templates, Request $request, bool $followUp): ?OutreachTemplate
    {
        $asked = $request->query('template');
        if (is_string($asked) && ctype_digit($asked) && ($picked = $templates->firstWhere('id', (int) $asked))) {
            return $picked;
        }

        return $templates->first(fn (OutreachTemplate $t) => $t->is_follow_up === $followUp) ?? $templates->first();
    }

    /**
     * What the "ready to send" box offers for a draft.
     *
     * @return array{mailto: string|null, tooLong: bool, instagramUrl: string|null}
     */
    private function ready(OutreachMessage $draft): array
    {
        if ($draft->channel === OutreachMessage::CHANNEL_INSTAGRAM) {
            return ['mailto' => null, 'tooLong' => false, 'instagramUrl' => $this->composer->instagramUrl($draft->address)];
        }

        $mailto = $this->composer->mailto($draft->address, (string) $draft->subject, $draft->body);
        $tooLong = $this->composer->mailtoTooLong($mailto);

        return [
            'mailto' => $tooLong ? $this->composer->mailtoWithoutBody($draft->address, (string) $draft->subject) : $mailto,
            'tooLong' => $tooLong,
            'instagramUrl' => null,
        ];
    }
}
