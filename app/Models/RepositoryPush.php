<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RepositoryPush extends Model
{
    protected $fillable = [
        'repository_id',
        'user_id',
        'branch',
        'commit_hash',
        'previous_hash',
    ];

    public function repository()
    {
        return $this->belongsTo(Repository::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}