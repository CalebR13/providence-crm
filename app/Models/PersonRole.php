<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PersonRole extends Model
{
    use HasFactory;

    protected $table = 'people_roles';

    protected $fillable = [
        'person_id',
        'role',
    ];

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
