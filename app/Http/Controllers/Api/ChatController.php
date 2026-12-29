<?php

namespace App\Http\Controllers\Api;

use App\Game\BattleShareManager;
use App\Game\ChatLinks;
use App\Game\ChatManager;
use App\Http\Controllers\Controller;
use App\Support\Universe;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ChatController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct(protected ChatManager $manager)
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the messages of a channel in json format.
     *
     * @return array
     */
    public function index(Request $request, $channel)
    {
        return $this->manager->show($request->user(), $channel, $request->integer('before') ?: null);
    }

    /**
     * Write to a channel.
     */
    public function store(Request $request, $channel)
    {
        $data = $request->validate(['message' => 'required_without:link|nullable|string|max:'.ChatManager::MAX_LENGTH] + ChatLinks::rules());

        $this->manager->write($request->user(), $channel, $data['message'] ?? '', $data['link'] ?? null);
    }

    /**
     * Delete a message of the global chat.
     */
    public function destroy(Request $request, $id)
    {
        abort_unless(ChatManager::isEnabled(), 404);

        $this->manager->delete($request->user(), $id);
    }

    /**
     * Add or remove the reaction of the player.
     *
     * @return array
     */
    public function react(Request $request, $channel, $id)
    {
        $data = $request->validate(['emoji' => ['required', Rule::in(ChatManager::REACTIONS)]]);

        return ['reactions' => $this->manager->react($request->user(), $channel, $id, $data['emoji'])];
    }

    /**
     * Show a battle from the chat.
     *
     * @return array
     */
    public function battle(BattleShareManager $shares, $token)
    {
        $share = Universe::inMain(fn () => $shares->find($token));

        abort_unless($share, 404);

        return Universe::inMain(fn () => $shares->battle($share, false));
    }

    /**
     * Translate a message.
     *
     * @return array
     */
    public function translate(Request $request, $channel, $id)
    {
        $text = $this->manager->translate($request->user(), $channel, $id);

        if ($text === null) {
            return response()->json(['problem' => $this->manager->problem($request->user())], 503);
        }

        return ['text' => $text];
    }
}
