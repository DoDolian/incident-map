<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Organization extends Model
{
    protected $fillable = ['name', 'code', 'address', 'phone'];

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function invitationCodes()
    {
        return $this->hasMany(InvitationCode::class);
    }
}