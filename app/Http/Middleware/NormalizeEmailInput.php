<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Lowercases and trims the `email` input.
 *
 * The app originally ran on MySQL, whose default collation compares emails
 * case-insensitively. PostgreSQL compares them exactly, so without this a user
 * who types "Jane@Example.com" could no longer log in, reset a password or be
 * recognised as an existing subscriber. Every stored email is lowercase.
 */
class NormalizeEmailInput
{
    public function handle(Request $request, Closure $next)
    {
        $email = $request->input('email');

        if (is_string($email)) {
            $request->merge(['email' => mb_strtolower(trim($email))]);
        }

        return $next($request);
    }
}
