<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Support\AndroidApp;
use Illuminate\Http\Request;

/**
 * Everything around the app for Android.
 */
class AndroidController extends Controller
{
    /**
     * Show the page with the download. The first player can see it before it is
     * open for everybody.
     */
    public function show(Request $request)
    {
        $release = AndroidApp::release();

        abort_unless($release && (AndroidApp::isPublic() || $request->user()?->id === 1), 404);

        return view('android', [
            'release' => $release,
            'isPublic' => AndroidApp::isPublic(),
        ]);
    }

    /**
     * The app asks which of its files are old. It only has files for everybody.
     */
    public function files(Request $request)
    {
        $response = response()->json(AndroidApp::files(), 200, [], JSON_UNESCAPED_SLASHES);

        $response->setEtag(md5($response->getContent()))->setPublic()->headers->addCacheControlDirective('no-cache');
        $response->isNotModified($request);

        return $response;
    }

    /**
     * Tell Android that the app belongs to this address.
     */
    public function links()
    {
        $fingerprint = (string) config('game.android.fingerprint');

        abort_unless(preg_match('/^([0-9A-F]{2}:){31}[0-9A-F]{2}$/D', $fingerprint), 404);

        return response()->json([[
            'relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => [
                'namespace' => 'android_app',
                'package_name' => config('game.android.package'),
                'sha256_cert_fingerprints' => [$fingerprint],
            ],
        ]], 200, [], JSON_UNESCAPED_SLASHES);
    }
}
