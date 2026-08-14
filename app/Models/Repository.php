<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Repository extends Model
{
    protected $fillable = [
        'owner_id',
        'name',
        'slug',
        'description',
        'visibility',
        'default_branch',
    ];

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function tags()
    {
        return $this->hasMany(RepositoryTag::class);
    }

    public function members()
    {
        return $this
            ->belongsToMany(User::class, 'repository_members')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function canRead(User $user): bool
    {
        return $this->visibility === 'public'
            || $this->owner_id === $user->id
            || $this->members()
                ->whereKey($user->id)
                ->exists();
    }

    public function canWrite(User $user): bool
    {
        return $this->owner_id === $user->id
            || $this->members()
                ->whereKey($user->id)
                ->wherePivotIn('role', ['write', 'admin'])
                ->exists();
    }

    public function canAdmin(User $user): bool
    {
        return $this->owner_id === $user->id
            || $this->members()
                ->whereKey($user->id)
                ->wherePivot('role', 'admin')
                ->exists();
    }

    public function isOwner(User $user): bool
    {
        return $this->owner_id === $user->id;
    }
}