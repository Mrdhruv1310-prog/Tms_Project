<?php

namespace App\Http\Middleware;

use App\Support\TaskUrlCipher;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectQueryToCipher
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && $request->query->count() > 0) {
            $token = TaskUrlCipher::encode($request->query->all(), context: 'tasks');

            if ($token !== '') {
                return redirect()->route('tasks.cipher', ['token' => $token]);
            }
        }

        return $next($request);
    }
}
