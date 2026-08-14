<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AccessToken extends Model {
    protected $fillable=['user_id','name','token_hash','last_used_at'];
    protected $hidden=['token_hash'];
    protected function casts(): array { return ['last_used_at'=>'datetime']; }
    public function user(){return $this->belongsTo(User::class);}
}
