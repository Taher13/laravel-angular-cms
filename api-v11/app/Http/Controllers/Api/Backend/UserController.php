<?php

namespace App\Http\Controllers\Api\Backend;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class UserController extends Controller
{
    public function index(): JsonResponse
    {
        $user = Auth::user()->load('roles.perms');

        return response()->json([
            'status' => true,
            'result' => [
                'id' => (int) $user->id,
                'email' => $user->email,
                'lastname' => $user->lastname,
                'firstname' => $user->firstname,
                'phone' => $user->phone,
                'active' => (bool) $user->active,
                'ip' => $user->ip,
                'timezone' => $user->timezone,
                'last_login_at' => $user->last_login_at,
                'created_at' => $user->created_at,
                'updated_at' => $user->updated_at,
                'roles' => $user->roles->map(function ($role) {
                    return [
                        'id' => (int) $role->id,
                        'name' => $role->name,
                        'display_name' => $role->display_name,
                        'description' => $role->description,
                        'created_at' => $role->created_at,
                        'updated_at' => $role->updated_at,
                        'permissions' => $role->perms->map(function ($permission) {
                            return [
                                'id' => (int) $permission->id,
                                'name' => $permission->name,
                                'display_name' => $permission->display_name,
                                'description' => $permission->description,
                                'created_at' => $permission->created_at,
                                'updated_at' => $permission->updated_at,
                            ];
                        })->values()->all(),
                    ];
                })->values()->all(),
            ],
        ], 200);
    }
}
