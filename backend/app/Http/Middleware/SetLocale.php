<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * US-1003 — API locale: Accept-Language (fr|ar|en) → authenticated user's
 * saved locale → fr.
 */
class SetLocale
{
    public const SUPPORTED = ['fr', 'ar', 'en'];

    public function handle(Request $request, Closure $next): Response
    {
        $header = $request->getPreferredLanguage(self::SUPPORTED);
        $explicit = $request->headers->has('Accept-Language') && $header && str_starts_with(strtolower($request->header('Accept-Language')), substr($header, 0, 2));

        $userLocale = $request->user('sanctum')?->locale ?? null;

        $locale = $explicit ? $header : (in_array($userLocale, self::SUPPORTED, true) ? $userLocale : 'fr');

        app()->setLocale($locale);

        $response = $next($request);
        $response->headers->set('Content-Language', $locale);

        return $response;
    }
}
