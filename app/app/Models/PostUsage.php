<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PostUsage extends Model
{
    protected $table = 'post_usage';

    protected $fillable = ['post_id', 'owner_id', 'space_id', 'quota_month'];

    protected function casts(): array
    {
        return ['quota_month' => 'date'];
    }
}
