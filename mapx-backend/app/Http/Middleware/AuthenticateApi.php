<?php

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Request;

class AuthenticateApi extends Middleware
{
    /** API requests never redirect to a web login page. */
    protected function redirectTo(Request $request): ?string
    {
        return null;
    }
}
