<?php

namespace App\Models;

use Database\Factories\ClassificationCodeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClassificationCode extends Model
{
    /** @use HasFactory<ClassificationCodeFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'title',
        'description',
    ];

    /**
     * @return HasMany<Archive, $this>
     */
    public function archives(): HasMany
    {
        return $this->hasMany(Archive::class);
    }

    /**
     * @return HasMany<Retention, $this>
     */
    public function retentions(): HasMany
    {
        return $this->hasMany(Retention::class);
    }
}
