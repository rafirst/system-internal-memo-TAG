<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $freshUser = $user instanceof User
            ? User::query()->find($user->getAuthIdentifier())
            : null;

        if ($user && (! $freshUser || ! $freshUser->is_active)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->withErrors(['username' => 'Akun ini telah dinonaktifkan.']);
        }

        return $next($request);
    }
}
