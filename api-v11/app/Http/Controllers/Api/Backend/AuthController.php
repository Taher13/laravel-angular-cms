<?php

namespace App\Http\Controllers\Api\Backend;

use App\Exceptions\EmailOrPasswordIncorrectException;
use App\Exceptions\ResourceException;
use App\Exceptions\UnauthorizedException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Tymon\JWTAuth\Exceptions\JWTException;
use Tymon\JWTAuth\Exceptions\TokenBlacklistedException;
use Tymon\JWTAuth\Exceptions\TokenExpiredException;
use Tymon\JWTAuth\Facades\JWTAuth;

class AuthController extends Controller
{
    public function postLogin(Request $request): JsonResponse
    {
        $credentials = $request->only('email', 'password');

        $validator = Validator::make($credentials, [
            'email' => 'required|between:3,64|email',
            'password' => 'required|min:8|max:30|alpha_num',
        ]);

        if ($validator->fails()) {
            throw new ResourceException($validator->errors()->first());
        }

        if (Auth::once($credentials)) {
            $user = Auth::user();

            if (! $user->can('auth.backend')) {
                throw new UnauthorizedException('You do not have permission to access.');
            }

            $token = JWTAuth::fromUser($user);

            return response()->json([
                'result' => [
                    'status' => true,
                    'token' => $token,
                ],
            ], 200);
        }

        throw new EmailOrPasswordIncorrectException;
    }

    public function postLogout(Request $request): JsonResponse
    {
        try {
            JWTAuth::unsetToken();
            JWTAuth::manager()->setRefreshFlow(false);
            JWTAuth::setRequest($request)->parseToken()->invalidate();

            return response()->json([
                'result' => [
                    'status' => true,
                ],
            ], 200);
        } catch (TokenExpiredException $e) {
            return response()->json([
                'status' => false,
                'status_code' => 401,
                'message' => 'token_expired',
            ], 401);
        } catch (TokenBlacklistedException $e) {
            return response()->json([
                'status' => false,
                'status_code' => 401,
                'message' => 'token_invalid',
            ], 401);
        } catch (JWTException $e) {
            return response()->json([
                'status' => false,
                'status_code' => 400,
                'message' => 'token_invalid',
            ], 400);
        }
    }

    public function postRefreshToken(Request $request): JsonResponse
    {
        try {
            JWTAuth::unsetToken();
            $token = JWTAuth::setRequest($request)
                ->parseToken()
                ->customClaims(['aud' => 'user'])
                ->refresh();

            return response()->json([
                'result' => [
                    'status' => true,
                    'token' => $token,
                ],
            ], 200);
        } catch (TokenBlacklistedException $e) {
            return response()->json([
                'status' => false,
                'status_code' => 401,
                'message' => 'token_invalid',
            ], 401);
        } catch (JWTException $e) {
            return response()->json([
                'status' => false,
                'status_code' => 400,
                'message' => 'token_invalid',
            ], 400);
        } finally {
            JWTAuth::claims([]);
            JWTAuth::manager()->setRefreshFlow(false);
        }
    }
}
