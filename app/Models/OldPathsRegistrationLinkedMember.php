<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OldPathsRegistrationLinkedMember extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['roles' => 'array'];
    }
}
