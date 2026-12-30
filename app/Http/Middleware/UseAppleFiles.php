<?php

namespace App\Http\Middleware;

use App\Support\AppleApp;
use Closure;
use Illuminate\Http\Request;

/**
 * The app for iPhone and iPad already has the images, styles and scripts. This
 * happens at the very end, so nothing of it gets into a cache or a message.
 */
class UseAppleFiles
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if (AppleApp::isRequest() && preg_match('~^(text/html|application/json)~', (string) $response->headers->get('Content-Type'))
            && is_string($content = $response->getContent())) {
            // The method of the parent keeps the original of the response.
            $response->setContent(AppleApp::useFiles($content));
        }

        return $response;
    }
}
