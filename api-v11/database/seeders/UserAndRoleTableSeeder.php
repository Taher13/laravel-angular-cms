<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserAndRoleTableSeeder extends Seeder
{
    public function run(): void
    {
        $ownerRole = Role::firstOrCreate(
            ['name' => 'owner'],
            ['display_name' => 'owner']
        );

        $permissions = [
            ['name' => 'auth.backend', 'display_name' => 'Login to backend'],
            ['name' => 'roles.index', 'display_name' => 'List Roles'],
            ['name' => 'roles.store', 'display_name' => 'Create Roles'],
            ['name' => 'roles.update', 'display_name' => 'Edit Roles'],
            ['name' => 'roles.destroy', 'display_name' => 'Delete Roles'],
            ['name' => 'users.index', 'display_name' => 'List Users'],
            ['name' => 'users.store', 'display_name' => 'Create Users'],
            ['name' => 'users.update', 'display_name' => 'Edit Users'],
            ['name' => 'users.destroy', 'display_name' => 'Delete Users'],
            ['name' => 'posts.index', 'display_name' => 'List Posts'],
            ['name' => 'posts.store', 'display_name' => 'Create Posts'],
            ['name' => 'posts.update', 'display_name' => 'Edit Posts'],
            ['name' => 'posts.destroy', 'display_name' => 'Delete Posts'],
            ['name' => 'posts.categories.index', 'display_name' => 'List Posts Categories'],
            ['name' => 'posts.categories.store', 'display_name' => 'Create Posts Categories'],
            ['name' => 'posts.categories.update', 'display_name' => 'Edit Posts Categories'],
            ['name' => 'posts.categories.destroy', 'display_name' => 'Delete Posts Categories'],
            ['name' => 'media.index', 'display_name' => 'List Media'],
            ['name' => 'media.store', 'display_name' => 'Create Media'],
            ['name' => 'media.update', 'display_name' => 'Edit Media'],
            ['name' => 'media.destroy', 'display_name' => 'Delete Media'],
            ['name' => 'media.categories.index', 'display_name' => 'List Media Categories'],
            ['name' => 'media.categories.store', 'display_name' => 'Create Media Categories'],
            ['name' => 'media.categories.update', 'display_name' => 'Edit Media Categories'],
            ['name' => 'media.categories.destroy', 'display_name' => 'Delete Media Categories'],
        ];

        $permissionIds = [];
        foreach ($permissions as $perm) {
            $model = Permission::firstOrCreate(
                ['name' => $perm['name']],
                ['display_name' => $perm['display_name']]
            );
            $permissionIds[] = $model->id;
        }

        $ownerRole->perms()->sync($permissionIds);

        $user = User::firstOrCreate(
            ['email' => 'admin@emcoo.com'],
            [
                'firstname' => 'Mark',
                'password' => 'adminmark',
                'active' => 1,
            ]
        );
        $user->last_login = now();
        $user->save();

        $user->attachRole($ownerRole);
    }
}
