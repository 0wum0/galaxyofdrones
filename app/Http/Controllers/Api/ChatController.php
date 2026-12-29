<?php

namespace App\Http\Controllers\Api;

use App\Game\ChatManager;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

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
        $data = $request->validate(['message' => 'required|string|max:'.ChatManager::MAX_LENGTH]);

        $this->manager->write($request->user(), $channel, $data['message']);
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
