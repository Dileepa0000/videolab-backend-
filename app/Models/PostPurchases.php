<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PostPurchases extends Model
{
    use HasFactory;

    protected $table = 'tbl_post_purchases';

    protected $fillable = [
        'user_id',
        'post_id',
        'creator_id',
        'price',
    ];

    public function user()
    {
        return $this->hasOne(Users::class, 'id', 'user_id');
    }

    public function post()
    {
        return $this->hasOne(Posts::class, 'id', 'post_id');
    }

    public function creator()
    {
        return $this->hasOne(Users::class, 'id', 'creator_id');
    }
}
