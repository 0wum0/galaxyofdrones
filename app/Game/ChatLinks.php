<?php

namespace App\Game;

use App\Models\BattleShare;
use App\Models\MarketOffer;
use App\Models\Planet;
use App\Models\Resource;
use App\Models\Unit;
use App\Models\User;
use App\Support\Universe;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A chat message can hold a planet, a battle or an offer of the market. The
 * browser only sends the number, everything that is shown comes from here.
 */
class ChatLinks
{
    const PLANET = 'planet';
    const BATTLE = 'battle';
    const OFFER = 'offer';
    const TYPES = [self::PLANET, self::BATTLE, self::OFFER];

    /**
     * The names of the goods, one page shows the same ones many times.
     */
    protected $names = [];

    public function __construct(protected BattleShareManager $shares, protected BattleReporter $reporter)
    {
    }

    /**
     * @return array
     */
    public static function rules()
    {
        return [
            'link' => 'nullable|array:type,id',
            'link.type' => ['required_with:link', Rule::in(static::TYPES)],
            'link.id' => 'required_with:link|integer|min:1',
        ];
    }

    /**
     * Create the link of a message.
     *
     * @return array|null
     */
    public function make(User $user, ?array $link)
    {
        if (! $link) {
            return null;
        }

        $values = match ($link['type']) {
            static::PLANET => $this->planet($link['id']),
            static::BATTLE => $this->battle($user, $link['id']),
            static::OFFER => $this->offer($link['id']),
        };

        if (! $values) {
            throw ValidationException::withMessages(['message' => trans('messages.chat.error.link')]);
        }

        return ['type' => $link['type'], 'galaxy' => static::galaxy()] + $values;
    }

    /**
     * Get the link for the player who reads it.
     *
     * @param string $galaxy where the player is at the moment
     *
     * @return array|null
     */
    public function show(?array $link, $galaxy)
    {
        if (! $link) {
            return null;
        }

        return [
            'type' => $link['type'],
            'id' => $link['id'],
            'title' => $this->title($link),
            'text' => match ($link['type']) {
                static::PLANET => "{$link['x']} | {$link['y']}",
                static::BATTLE => trans('messages.chat.link.'.($link['is_won'] ? 'won' : 'lost'), ['name' => $link['name']]),
                static::OFFER => trans('messages.chat.link.price', ['price' => $this->number($link['price'])]),
            },
            'x' => $link['x'] ?? null,
            'y' => $link['y'] ?? null,
            'kind' => $link['kind'] ?? static::PLANET,
            'item' => $link['item'] ?? null,
            'is_here' => $link['galaxy'] === $galaxy,
        ];
    }

    /**
     * @return string
     */
    public function title(array $link)
    {
        return match ($link['type']) {
            static::PLANET, static::BATTLE => $link['title'],
            static::OFFER => $this->number($link['quantity']).' '.$this->name($link['kind'], $link['item']),
        };
    }

    /**
     * Get the name of the galaxy, every season has its own one.
     *
     * @return string
     */
    public static function galaxy()
    {
        return Universe::isSeason() ? 'season-'.Universe::season()->id : Universe::MAIN;
    }

    protected function planet($id)
    {
        $planet = Planet::find($id);

        return $planet ? [
            'id' => $planet->id,
            'title' => $planet->display_name,
            'x' => (int) $planet->x,
            'y' => (int) $planet->y,
            'item' => $planet->resource_id,
        ] : null;
    }

    protected function battle(User $user, $id)
    {
        $battleLog = $user->battleLogs()->find($id);

        if (! $battleLog || ! $this->shares->canShare($battleLog)) {
            return null;
        }

        $this->shares->share($user, $battleLog->id);
        $share = BattleShare::with('user', 'battleLog.attacker', 'battleLog.defender')
            ->where(['battle_log_id' => $battleLog->id, 'user_id' => $user->id])->first();

        return [
            'id' => $share->token,
            'title' => $battleLog->attacker->username.' – '.$this->reporter->defenderName($battleLog),
            'name' => $user->username,
            'is_won' => $this->shares->isWon($share),
        ];
    }

    protected function offer($id)
    {
        $offer = MarketOffer::open()->find($id);

        return $offer ? [
            'id' => $offer->id,
            'kind' => $offer->resource_id ? 'resource' : 'unit',
            'item' => $offer->resource_id ?: $offer->unit_id,
            'quantity' => $offer->quantity,
            'price' => $offer->price,
        ] : null;
    }

    protected function name($kind, $id)
    {
        return $this->names["{$kind}-{$id}"] ??= ($kind === 'unit' ? Unit::find($id) : Resource::find($id))?->translation('name') ?? '–';
    }

    protected function number($value)
    {
        return number_format($value, 0, '', app()->getLocale() === 'de' ? '.' : ',');
    }
}
