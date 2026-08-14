<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Relations\Pivot;
class RepositoryMember extends Pivot { protected $table='repository_members'; protected $fillable=['repository_id','user_id','role']; }
