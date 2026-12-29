<?php

namespace App\Transformers;

use App\Game\ChatLinks;
use App\Models\Message;
use Illuminate\Contracts\Auth\Factory as Auth;

class ConversationTransformer extends Transformer
{
    /**
     * The auth instance.
     *
     * @var Auth
     */
    protected $auth;

    /**
     * Constructor.
     */
    public function __construct(Auth $auth)
    {
        $this->auth = $auth;
    }

    /**
     * {@inheritdoc}
     *
     * @param Message $item
     */
    public function transform($item)
    {
        return [
            'id' => $item->id,
            'message' => $item->message,
            'link' => app(ChatLinks::class)->show($item->link, ChatLinks::galaxy()),
            'created_at' => $item->created_at->toDateTimeString(),
            'is_own' => $item->sender_id == $this->auth->guard()->id(),
        ];
    }
}
