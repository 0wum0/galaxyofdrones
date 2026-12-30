<?php

namespace App\Game;

use App\Models\Alliance;
use App\Models\BattleLog;
use App\Models\CouncilSession;
use App\Models\Enemy;
use App\Models\GalaxyEvent;
use App\Models\Grid;
use App\Models\Invasion;
use App\Models\MarketSale;
use App\Models\Megastructure;
use App\Models\Moon;
use App\Models\News;
use App\Models\Planet;
use App\Models\PlanetAward;
use App\Models\Resource;
use App\Models\Unit;
use App\Models\User;
use App\Models\Wormhole;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The galactic newspaper and the hall of fame.
 */
class NewsManager
{
    /**
     * Fights between bots have to be bigger to be interesting.
     */
    const BOT_FACTOR = 5;

    /**
     * The price has to change by this part and needs some sales.
     */
    const PRICE_CHANGE = 0.2;
    const PRICE_SALES = 3;

    /**
     * Constructor.
     */
    public function __construct(protected DiscordManager $discordManager)
    {
    }

    /**
     * Write an article.
     *
     * @return News|null
     */
    public function write($type, $image, array $data)
    {
        if (! config('game.news.is_enabled')) {
            return null;
        }

        $news = News::create(['type' => $type, 'image' => $image, 'data' => $data]);

        if (config('game.news.is_discord_enabled') && config('game.news.discord_url')) {
            $this->discordManager->write(null, $news->title, $news->body, $image);
        }

        return $news;
    }

    /**
     * Write about a battle of two players.
     */
    public function battle(BattleLog $battleLog, $isOccupied = false)
    {
        $attacker = $battleLog->attacker;
        $defender = $battleLog->defender;

        if (! $attacker || ! $defender || $battleLog->type == BattleLog::TYPE_SCOUT) {
            return;
        }

        $isBotFight = $attacker->is_bot && $defender->is_bot;

        if ($isOccupied && ! $isBotFight) {
            $this->write('conquest', 'news-conquest', [
                'attacker' => $attacker->username,
                'defender' => $defender->username,
                'planet' => $battleLog->end_name,
            ]);

            return;
        }

        $units = $battleLog->attackerUnits()->get()->concat($battleLog->defenderUnits()->get());
        $losses = (int) $units->sum('pivot.losses');

        if ($losses < config('game.news.min_losses') * ($isBotFight ? static::BOT_FACTOR : 1)) {
            return;
        }

        $value = $units->sum(fn (Unit $unit) => $unit->pivot->losses * $unit->getRawOriginal('train_cost'));
        $best = $this->battleQuery()->where('battle_logs.id', '!=', $battleLog->id)->value('value');
        $hasWon = $battleLog->winner == BattleLog::WINNER_ATTACKER;

        $this->write($best && $value > $best ? 'record' : 'battle', $best && $value > $best ? 'news-record' : 'news-battle', [
            'attacker' => $attacker->username,
            'defender' => $defender->username,
            'winner' => $hasWon ? $attacker->username : $defender->username,
            'loser' => $hasWon ? $defender->username : $attacker->username,
            'planet' => $battleLog->end_name,
            'losses' => $losses,
        ]);
    }

    /**
     * Write about a new alliance.
     */
    public function alliance(Alliance $alliance, User $user)
    {
        $this->write('alliance', 'news-alliance', [
            'alliance' => $alliance->name,
            'tag' => $alliance->tag,
            'user' => $user->username,
        ]);
    }

    /**
     * Write about a defeated boss.
     */
    public function boss(Enemy $enemy, Alliance $alliance, $count)
    {
        $this->write('boss', 'news-boss', [
            'alliance' => $alliance->name,
            'boss' => $enemy->name,
            'level' => $enemy->level,
            'count' => (int) $count,
        ]);
    }

    /**
     * Write about an event which has started.
     */
    public function event(GalaxyEvent $event)
    {
        $this->write('event', "event-{$event->type}", [
            'event' => ["messages.event.types.{$event->type}.name"],
            'bonus' => (int) $event->bonus,
        ]);
    }

    /**
     * A wormhole has been opened.
     */
    public function wormhole(Wormhole $wormhole)
    {
        $this->write('wormhole', 'discovery-wormhole', [
            'x' => (string) $wormhole->x,
            'y' => (string) $wormhole->y,
            'end_x' => (string) $wormhole->end_x,
            'end_y' => (string) $wormhole->end_y,
            'hours' => (int) round($wormhole->created_at->diffInHours($wormhole->ended_at, true)),
        ]);
    }

    /**
     * An alliance has finished a level of a megastructure.
     */
    public function megastructure(Alliance $alliance, Megastructure $structure)
    {
        $this->write('megastructure', "megastructure-{$structure->type}", [
            'alliance' => $alliance->name,
            'structure' => ["messages.megastructure.types.{$structure->type}.name"],
            'level' => (int) $structure->level,
        ]);
    }

    /**
     * An alliance has lost a level of its megastructure.
     */
    public function siege(User $attacker, Alliance $alliance, Megastructure $structure)
    {
        $this->write('siege', 'megastructure-damaged', [
            'user' => $attacker->username,
            'alliance' => $alliance->name,
            'structure' => ["messages.megastructure.types.{$structure->type}.name"],
        ]);
    }

    /**
     * The debris of a battle has formed a moon.
     */
    public function moon(Moon $moon)
    {
        $this->write('moon', "moon-{$moon->type}", ['planet' => $moon->planet->display_name]);
    }

    /**
     * The swarm is coming.
     */
    public function invasion(Invasion $invasion)
    {
        $this->write('invasion', 'swarm-nest', [
            'count' => (int) $invasion->nest_count,
            'hours' => (int) round($invasion->created_at->diffInHours($invasion->ended_at, true)),
        ]);
    }

    /**
     * The swarm is defeated or has won.
     */
    public function invasionEnd(Invasion $invasion, $isWon, ?Alliance $alliance)
    {
        $type = $isWon ? ($alliance ? 'invasion_won' : 'invasion_over') : 'invasion_lost';

        $this->write($type, $isWon ? 'news-conquest' : 'swarm-nest', [
            'alliance' => (string) $alliance?->name,
            'count' => (int) $invasion->nest_count,
            'defeated' => (int) $invasion->defeated_count,
        ]);
    }

    /**
     * The council has decided.
     */
    public function law(CouncilSession $session)
    {
        $this->write('law', "law-{$session->law}", [
            'law' => ["messages.council.laws.{$session->law}.name"],
            'days' => (int) max(1, round(Carbon::now()->diffInDays($session->ended_at, true))),
        ]);
    }

    /**
     * Write about the highest tier of an achievement.
     */
    public function title(User $user, $type, $tier)
    {
        if ($user->is_bot) {
            return;
        }

        $this->write('title', "achievement-{$type}", [
            'user' => $user->username,
            'title' => ["messages.achievement.types.{$type}.titles.{$tier}"],
        ]);
    }

    /**
     * Write about a player who has chosen the first path.
     */
    public function path(User $user, $path)
    {
        if ($user->is_bot) {
            return;
        }

        $this->write('path', "path-{$path}", [
            'user' => $user->username,
            'path' => ["messages.technology.paths.{$path}.name"],
        ]);
    }

    /**
     * A building has got another star. A player with many buildings must not
     * fill the newspaper, so the same star is only news once a day.
     */
    public function masterwork(Grid $grid, $star)
    {
        $user = $grid->planet->user;
        $isComplete = $star >= MasterworkManager::MAX_STARS;

        if ($user->is_bot || (! $isComplete && ! Cache::add('news-masterwork-'.config('universe.current')."-{$user->id}-{$star}", true, Carbon::now()->addDay()))) {
            return;
        }

        $this->write($isComplete ? 'masterwork_complete' : 'masterwork', 'masterwork', $this->place($grid->planet) + [
            'building' => [$grid->building->name['en'] ?? $grid->building->translation('name')],
            'star' => (int) $star,
            'max' => MasterworkManager::MAX_STARS,
        ]);
    }

    /**
     * A planet has got a focus.
     */
    public function focus(Planet $planet, $type)
    {
        if (! $planet->user->is_bot) {
            $this->write('focus', "focus-{$type}", $this->place($planet) + ['focus' => ["messages.focus.types.{$type}.name"]]);
        }
    }

    /**
     * A player has bought a monument.
     */
    public function monument(Planet $planet, $type)
    {
        if (! $planet->user->is_bot) {
            $this->write('monument', in_array($type, DecorManager::EPIC, true) ? 'monument-epic' : 'decor', $this->place($planet) + ['monument' => ["messages.decor.names.monument.{$type}"]]);
        }
    }

    /**
     * The visitors have chosen the most beautiful planet of the week.
     */
    public function beauty(PlanetAward $award)
    {
        $this->write('beauty', 'beauty', $this->place($award->planet) + ['count' => (int) $award->hearts]);
    }

    /**
     * Get the planet for an article which can be visited.
     *
     * @return array
     */
    protected function place(Planet $planet)
    {
        return ['user' => $planet->user->username, 'planet' => $planet->display_name, 'planet_id' => (string) $planet->id];
    }

    /**
     * Remember the price of a sale.
     */
    public function sale($kind, $itemId, $quantity, $price)
    {
        MarketSale::create(['item' => "{$kind}-{$itemId}", 'quantity' => $quantity, 'price' => $price]);
    }

    /**
     * Once a day: compare the prices and remove the old articles.
     */
    public function run()
    {
        if (! Cache::add('news-run', true, Carbon::now()->addDay())) {
            return;
        }

        $this->prices();

        MarketSale::where('created_at', '<', Carbon::now()->subDays(3))->delete();
        News::where('created_at', '<', Carbon::now()->subDays(max(1, config('game.news.keep_days'))))->delete();
    }

    /**
     * Write about the biggest change of a price.
     */
    protected function prices()
    {
        $prices = fn ($from, $to) => MarketSale::where('created_at', '>=', Carbon::now()->subDays($from))
            ->where('created_at', '<', Carbon::now()->subDays($to))
            ->selectRaw('item, sum(price) / sum(quantity) as price, count(*) as count')
            ->groupBy('item')
            ->toBase()
            ->get()
            ->where('count', '>=', static::PRICE_SALES)
            ->pluck('price', 'item');

        $before = $prices(2, 1);

        $changes = $prices(1, 0)
            ->filter(fn ($price, $item) => $before->get($item) > 0)
            ->map(fn ($price, $item) => $price / $before->get($item) - 1)
            ->filter(fn ($change) => abs($change) >= static::PRICE_CHANGE)
            ->sortByDesc(fn ($change) => abs($change));

        if ($changes->isEmpty()) {
            return;
        }

        [$kind, $id] = explode('-', $changes->keys()->first());
        $item = $kind === 'unit' ? Unit::find($id) : Resource::find($id);

        if ($item) {
            $this->write($changes->first() > 0 ? 'price_up' : 'price_down', 'news-market', [
                'item' => [$item->name['en'] ?? $item->translation('name')],
                'percent' => (int) round(abs($changes->first()) * 100),
            ]);
        }
    }

    /**
     * Get the articles of a page.
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function paginate()
    {
        return News::orderByDesc('id')->paginate(10);
    }

    /**
     * Get the last articles for the start page.
     *
     * @return Collection
     */
    public function latest($count = 3)
    {
        return config('game.news.is_enabled') && config('game.news.is_public')
            ? News::orderByDesc('id')->limit($count)->get()
            : new Collection();
    }

    /**
     * @return array
     */
    public function transform(News $news)
    {
        return [
            'id' => $news->id,
            'type' => $news->type,
            'image' => static::image($news->image),
            'title' => $news->title,
            'body' => $news->body,
            'planet_id' => VisitManager::isEnabled() && isset($news->data['planet_id']) ? (int) $news->data['planet_id'] : null,
            'created_at' => $news->created_at->toDateTimeString(),
        ];
    }

    /**
     * Get the address of an image.
     *
     * @return string
     */
    public static function image($name)
    {
        return asset("images/art/{$name}.jpg");
    }

    /**
     * Get the hall of fame.
     *
     * @return array
     */
    public function fame()
    {
        return Cache::remember('hall-of-fame', 300, fn () => [
            'records' => array_values(array_filter([
                $this->record('level', User::whereNotNull('started_at')->orderByDesc('experience')->orderBy('id')->first(), fn ($user) => $user->level),
                $this->rank('planet', 'planet_count'),
                $this->rank('battle', 'winning_battle_count'),
                $this->rank('expedition', 'expedition_count'),
                $this->allianceRecord(),
            ])),
            'battles' => $this->battleQuery()->limit(10)->get()->map(fn (BattleLog $battleLog) => [
                'id' => $battleLog->id,
                'attacker' => $battleLog->attacker->username,
                'defender' => $battleLog->defender->username,
                'has_attacker_won' => $battleLog->winner == BattleLog::WINNER_ATTACKER,
                'planet' => $battleLog->end_name,
                'losses' => (int) $battleLog->losses,
                'value' => (int) $battleLog->value,
                'created_at' => $battleLog->created_at->toDateTimeString(),
            ])->all(),
        ]);
    }

    /**
     * Get the battles of players, the biggest first. The losses are measured by
     * the energy which was needed to train the units.
     */
    protected function battleQuery()
    {
        return BattleLog::query()
            ->with('attacker', 'defender')
            ->join('battle_log_unit', 'battle_log_unit.battle_log_id', '=', 'battle_logs.id')
            ->join('units', 'units.id', '=', 'battle_log_unit.unit_id')
            ->whereNotNull('battle_logs.attacker_id')
            ->whereNotNull('battle_logs.defender_id')
            ->where('battle_logs.type', '!=', BattleLog::TYPE_SCOUT)
            ->groupBy('battle_logs.id', 'battle_logs.attacker_id', 'battle_logs.defender_id', 'battle_logs.winner', 'battle_logs.end_name', 'battle_logs.created_at')
            ->select('battle_logs.id', 'battle_logs.attacker_id', 'battle_logs.defender_id', 'battle_logs.winner', 'battle_logs.end_name', 'battle_logs.created_at')
            ->selectRaw(Universe::sql('sum(battle_log_unit.losses) as losses, sum(battle_log_unit.losses * units.train_cost) as value'))
            ->havingRaw(Universe::sql('sum(battle_log_unit.losses) > 0'))
            ->orderByDesc('value')
            ->orderBy('battle_logs.id');
    }

    protected function rank($type, $column)
    {
        $user = User::query()
            ->join('ranks', 'ranks.user_id', '=', 'users.id')
            ->where("ranks.{$column}", '>', 0)
            ->orderByDesc("ranks.{$column}")
            ->orderBy('users.id')
            ->select('users.*', "ranks.{$column} as record")
            ->first();

        return $this->record($type, $user, fn ($user) => (int) $user->record);
    }

    protected function record($type, ?User $user, callable $value)
    {
        return $user ? [
            'type' => $type,
            'image' => static::image("achievement-{$type}"),
            'name' => $user->username,
            'username' => $user->username,
            'value' => $value($user),
        ] : null;
    }

    protected function allianceRecord()
    {
        $alliance = Alliance::where('boss_level', '>', 0)->orderByDesc('boss_level')->orderBy('id')->first();

        return $alliance ? [
            'type' => 'boss',
            'image' => static::image('news-boss'),
            'name' => $alliance->name,
            'username' => null,
            'value' => (int) $alliance->boss_level,
        ] : null;
    }
}
