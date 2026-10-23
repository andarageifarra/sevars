<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LetterNumberCounter extends Model
{
    protected $fillable = ['series', 'year', 'last_number'];
}
