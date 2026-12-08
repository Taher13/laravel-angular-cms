<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Tymon\JWTAuth\Contracts\JWTSubject;

class User extends Authenticatable implements JWTSubject
{
    use TimestampsFormatTrait;

    protected $table = 'user';

    protected $fillable = [
        'lastname',
        'firstname',
        'email',
        'password',
        'active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    public $timestamps = true;

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'active' => 'boolean',
        ];
    }

    public function getJWTIdentifier(): mixed
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims(): array
    {
        return [
            'aud' => 'user',
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user', 'user_id', 'role_id');
    }

    public function attachRole(Role|int $role): void
    {
        $roleId = $role instanceof Role ? $role->getKey() : $role;
        $this->roles()->syncWithoutDetaching([$roleId]);
    }

    public function hasRole(string $name): bool
    {
        return $this->roles()->where('name', $name)->exists();
    }

    public function hasPermission(string $permission): bool
    {
        return $this->roles()
            ->whereHas('perms', fn ($query) => $query->where('name', $permission))
            ->exists();
    }

    public function can($abilities, $arguments = []): bool
    {
        if (is_string($abilities) && empty($arguments) && $this->hasPermission($abilities)) {
            return true;
        }

        return parent::can($abilities, $arguments);
    }
}
