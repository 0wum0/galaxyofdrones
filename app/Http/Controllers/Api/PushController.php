<?php

namespace App\Http\Controllers\Api;

use App\Game\PushManager;
use App\Http\Controllers\Controller;
use App\Models\PushSubscription;
use App\Support\ApplePush;
use App\Support\WebPush;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class PushController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected PushManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
        $this->middleware('throttle:6,1')->only('test');
    }

    /**
     * Save the device.
     */
    public function update(Request $request)
    {
        abort_unless(config('game.push.is_enabled'), 404);

        $endpoint = $request->input('endpoint');

        // The rest of the address is a secret, but an unknown service has to be noticed.
        if (is_string($endpoint) && ! preg_match(WebPush::PATTERN, $endpoint)) {
            Log::error('Unknown push service', ['host' => mb_substr((string) parse_url($endpoint, PHP_URL_HOST), 0, 100)]);
        }

        // Our app on an iPhone has no keys.
        $rule = ApplePush::isAddress($endpoint) ? 'nullable' : 'required';
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000', 'regex:'.WebPush::PATTERN],
            // An uncompressed point of the curve and 16 random bytes.
            'public_key' => [$rule, 'string', 'regex:/^B[A-Za-z0-9_-]{86}=?$/D'],
            'auth_token' => [$rule, 'string', 'regex:/^[A-Za-z0-9_-]{22}(?:==)?$/D'],
            'types' => 'present|array',
            'types.*' => [Rule::in(array_keys(PushManager::TYPES))],
        ]);

        $this->manager->subscribe($request->user(), $data['endpoint'], $data['public_key'] ?? '', $data['auth_token'] ?? '', $data['types']);

        return response()->noContent();
    }

    /**
     * Send a message to the device, so the player sees that it works.
     */
    public function test(Request $request)
    {
        $data = $request->validate(['endpoint' => 'required|string|max:2000']);

        $subscription = PushSubscription::where('user_id', $request->user()->id)
            ->where('hash', hash('sha256', $data['endpoint']))
            ->firstOrFail();

        $status = $this->manager->test($subscription);
        $isSent = $status >= 200 && $status < 300;

        if (! $isSent) {
            Log::error('Push test failed', ['host' => parse_url($subscription->endpoint, PHP_URL_HOST), 'status' => $status]);
        }

        return ['is_sent' => $isSent, 'status' => $status];
    }

    /**
     * Remove the device.
     */
    public function destroy(Request $request)
    {
        $data = $request->validate(['endpoint' => 'required|string|max:2000']);

        $this->manager->unsubscribe($request->user(), $data['endpoint']);

        return response()->noContent();
    }
}
