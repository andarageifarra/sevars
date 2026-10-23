<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    /** @use HasFactory<Role> */
    use HasFactory;

    public const ADMIN = 'admin';

    public const STAF_TU = 'staf_tu';

    public const KEPALA_TU = 'kepala_tu';

    public const KEPALA_SEKOLAH = 'kepala_sekolah';

    /**
     * The only roles that may exist in SEVARS.
     *
     * @return string[]
     */
    public static function allowedSlugs(): array
    {
        return [
            self::ADMIN,
            self::STAF_TU,
            self::KEPALA_TU,
            self::KEPALA_SEKOLAH,
        ];
    }

    /**
     * @var list<string>
     */
    protected $fillable = [
        'slug',
        'name',
        'description',
    ];

    /**
     * Users holding this role.
     *
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
