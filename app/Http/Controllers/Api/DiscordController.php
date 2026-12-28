<?php

namespace App\Http\Controllers\Api;

use App\Game\DiscordManager;
use App\Http\Controllers\Controller;
use App\Models\DiscordMessage;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DiscordController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected DiscordManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the settings. The address is a secret and is never shown again.
     *
     * @return array
     */
    public function index()
    {
        $user = auth()->user()->fresh();

        return [
            'is_connected' => $user->hasDiscord(),
            'types' => $user->discord_types ?? array_keys(DiscordManager::TYPES),
        ];
    }

    /**
     * Save the settings.
     *
     * @return array
     */
    public function update(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'webhook' => [$user->hasDiscord() ? 'nullable' : 'required', 'string', 'regex:'.DiscordManager::PATTERN],
            'types' => 'present|array',
            'types.*' => [Rule::in(array_keys(DiscordManager::TYPES))],
        ], ['webhook.regex' => trans('messages.discord.invalid')]);

        $user->update(['discord_types' => array_values(array_unique($data['types']))]
            + (empty($data['webhook']) ? [] : ['discord_webhook' => $data['webhook']]));

        if (! empty($data['webhook'])) {
            $this->manager->write($user, trans('messages.discord.connected'), trans('messages.discord.connected_text'), 'news-discord');
        }

        return $this->index();
    }

    /**
     * Remove the address.
     *
     * @return array
     */
    public function destroy()
    {
        auth()->user()->update(['discord_webhook' => null]);
        DiscordMessage::where('user_id', auth()->id())->delete();

        return $this->index();
    }
}
