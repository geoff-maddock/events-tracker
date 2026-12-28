<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A one-time code emailed for signing in (#2581). Only LoginCodes reads or writes these.
 *
 * @property int                        $id
 * @property string                     $email
 * @property string                     $code_hash
 * @property int                        $attempts
 * @property \Illuminate\Support\Carbon $expires_at
 */
class LoginCode extends Model
{
    protected $fillable = ['email', 'code_hash', 'expires_at'];

    protected $hidden = ['code_hash'];

    protected $casts = [
        'attempts' => 'integer',
        'expires_at' => 'datetime',
    ];
}
