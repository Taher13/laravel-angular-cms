<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Symfony\Component\HttpFoundation\Response;
use Tymon\JWTAuth\Exceptions\JWTException;
use Tymon\JWTAuth\Exceptions\TokenBlacklistedException;
use Tymon\JWTAuth\Exceptions\TokenExpiredException;
use Tymon\JWTAuth\Exceptions\TokenInvalidException;
use Tymon\JWTAuth\JWTAuth;

class UserAuthMiddleware
{
    public function __construct(private JWTAuth $jwt) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->jwt->unsetToken();
        $this->jwt->manager()->setRefreshFlow(false);

        if (! $token = $this->jwt->setRequest($request)->getToken()) {
            return $this->respond('tymon.jwt.absent', 'token_not_provided', 400);
        }

        try {
            $payload = $this->jwt->setToken($token)->getPayload();
            $aud = $payload->get('aud');
            $isUserAudience = $aud === 'user' || (is_array($aud) && in_array('user', $aud, true));

            if ($isUserAudience) {
                $user = User::find($payload->get('sub'));

                if (is_null($user)) {
                    return $this->respond('tymon.jwt.user_not_found', 'user_not_found', 404);
                }

                Auth::onceUsingId($user->id);
                $request->setUserResolver(fn () => $user);
            } else {
                throw new TokenInvalidException;
            }
        } catch (TokenExpiredException $e) {
            return $this->respond('tymon.jwt.expired', 'token_expired', 401, [$e]);
        } catch (TokenBlacklistedException $e) {
            return $this->respond('tymon.jwt.invalid', 'token_invalid', 401, [$e]);
        } catch (JWTException $e) {
            return $this->respond('tymon.jwt.invalid', 'token_invalid', 400, [$e]);
        }

        Event::dispatch('tymon.jwt.valid', $user);

        return $next($request);
    }

    protected function respond(string $event, string $error, int $status, array $payload = []): Response
    {
        $response = Event::until($event, $payload);

        return $response ?: response()->json([
            'status' => false,
            'status_code' => $status,
            'message' => $error,
        ], $status);
    }
}
