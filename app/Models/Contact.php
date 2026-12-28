<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Contact extends Model
{
    protected static function booted(): void
    {
        // hidden along with an unlisted entity it belongs to
        static::addGlobalScope('listedEntity', \App\Models\Scopes\UnlistedEntityScope::following('id', 'contact_entity.contact_id'));
    }

    /**
     * The database table used by the model.
     *
     * @var string
     */
    protected $table = 'contacts';

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = ['name', 'email', 'phone', 'other', 'type', 'visibility_id'];

    /**
     * The hold is outreach's business: it stays out of API and JSON output.
     *
     * @var list<string>
     */
    protected $hidden = ['auto_mail_hold'];

    /**
     * auto_mail_hold is left out of $fillable on purpose: only the outreach
     * review queue sets it, so the contact form and the API cannot clear it.
     */
    protected $casts = [
        'auto_mail_hold' => 'boolean',
    ];

    /**
     * Contacts that automatic mail (reminders, update summaries) may go to:
     * an email address and no hold from outreach discovery.
     *
     * @param  Builder<Contact>  $query
     * @return Builder<Contact>
     */
    public function scopeReceivesAutoMail(Builder $query): Builder
    {
        return $query->whereNotNull($query->qualifyColumn('email'))
            ->where($query->qualifyColumn('email'), '!=', '')
            ->where($query->qualifyColumn('auto_mail_hold'), false);
    }

    /**
     * The same rule as scopeReceivesAutoMail(), for a loaded contact.
     */
    public function receivesAutoMail(): bool
    {
        return trim((string) $this->email) !== '' && !$this->auto_mail_hold;
    }

    /**
     * Whether $user may see this contact on $entity: public for everyone,
     * guarded for anyone signed in, and anything else (private, or no
     * visibility set) only for people who can edit the entity. This is for
     * showing it; mail the site sends to a contact doesn't depend on it.
     */
    public function isVisibleTo(?User $user, Entity $entity): bool
    {
        return match ((int) $this->visibility_id) {
            Visibility::VISIBILITY_PUBLIC => true,
            Visibility::VISIBILITY_GUARDED => $user !== null,
            default => false,
        } || ($user !== null && $user->can('update', $entity));
    }

    /**
     * Get the visibility of the contact.
     *
     * @return BelongsTo<Visibility, $this>
     */
    public function visibility(): BelongsTo
    {
        return $this->belongsTo(Visibility::class);
    }

    /**
     * Get the entities that belong to the contact.
     */
    public function entities(): BelongsToMany
    {
        return $this->belongsToMany('App\Models\Entity')->withTimestamps();
    }
}
