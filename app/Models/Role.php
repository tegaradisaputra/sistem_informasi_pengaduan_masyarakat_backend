<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Role extends Model
{
    //
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name'
    ];

    public const WARGA = 'warga';
    public const PETUGAS = 'petugas';
    public const ADMIN = 'admin';

    public function users(): HasMany {
        return $this->hasMany(User::class);
    }
}
