<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Tymon\JWTAuth\Facades\JWTAuth;
use Tymon\JWTAuth\Exceptions\JWTException;
use Tymon\JWTAuth\Exceptions\TokenExpiredException;
use Tymon\JWTAuth\Exceptions\TokenInvalidException;

class JwtAuthMiddleware2
{
    public function handle(Request $request, Closure $next)
    {
        try {

            $user = JWTAuth::parseToken()->authenticate();

        } catch (TokenExpiredException $e) {

            return response()->json([
                'message' => 'Token expired. Please login again.'
            ], 401);

        } catch (TokenInvalidException $e) {

            return response()->json([
                'message' => 'Invalid token.'
            ], 401);

        } catch (JWTException $e) {

            return response()->json([
                'message' => 'Token not found.'
            ], 401);
        }

        if (!$user) {
            return response()->json([
                'message' => 'Unauthorized user.'
            ], 401);
        }

        return $next($request);
    }
}