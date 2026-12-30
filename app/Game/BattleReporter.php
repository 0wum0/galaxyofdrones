<?php

namespace App\Game;

use App\Models\BattleLog;
use App\Models\Enemy;
use App\Models\User;
use App\Support\Language;
use Illuminate\Support\Collection;

/**
 * The computer of the ship tells the story of a battle. The texts are chosen
 * by the number of the battle, so a report never changes. It only uses numbers
 * that are already shown to the player.
 */
class BattleReporter
{
    /**
     * A fight with less losses was easy.
     */
    const EASY_RATE = .2;

    const ICONS = [
        'start' => 'fa-rocket',
        'contact' => 'fa-crosshairs',
        'losses' => 'fa-heart-broken',
        'buildings' => 'fa-industry',
        'loot' => 'fa-box-open',
        'result' => 'fa-flag',
        'comment' => 'fa-robot',
    ];

    /**
     * The images and the moods of the results.
     */
    const RESULTS = [
        'attack_won' => ['log-victory', 'good'],
        'attack_lost' => ['log-defeat', 'bad'],
        'occupy_won' => ['news-conquest', 'good'],
        'defense_won' => ['log-defense', 'good'],
        'defense_lost' => ['log-defeat', 'bad'],
        'scout_won' => ['log-scout', 'scout'],
        'scout_lost' => ['log-defeat', 'bad'],
        'scout_caught' => ['log-defense', 'good'],
        'space_won' => ['fleet-raid', 'good'],
        'space_lost' => ['log-defeat', 'bad'],
        'convoy_won' => ['fleet-escort', 'good'],
        'convoy_lost' => ['log-defeat', 'bad'],
        'siege_won' => ['megastructure-siege', 'good'],
        'siege_lost' => ['log-defeat', 'bad'],
        'guard_won' => ['megastructure-guard', 'good'],
        'guard_lost' => ['megastructure-damaged', 'bad'],
        'moon_won' => ['moon-fortress', 'good'],
        'moon_lost' => ['log-defeat', 'bad'],
        'moonguard_won' => ['moon-radar', 'good'],
        'moonguard_lost' => ['log-defeat', 'bad'],
        'enemy_won' => ['log-victory', 'good'],
        'enemy_lost' => ['news-boss', 'enemy'],
    ];

    /**
     * Get the name of the defender.
     *
     * @return string
     */
    public function defenderName(BattleLog $battleLog)
    {
        if ($battleLog->enemy_type !== null) {
            return trans('messages.enemy.title', [
                'name' => Enemy::nameOf($battleLog->enemy_type, $battleLog->enemy_level),
                'level' => $battleLog->enemy_level,
            ]);
        }

        return $battleLog->defender_id
            ? $battleLog->defender->username
            : trans('messages.free');
    }

    /**
     * Tell the story from the view of the player.
     *
     * @return array
     */
    public function report(BattleLog $battleLog, User $user, $defender)
    {
        $isAttacker = $battleLog->attacker_id == $user->id;
        $isWon = $isAttacker === ($battleLog->winner == BattleLog::WINNER_ATTACKER);
        $own = $isAttacker ? $battleLog->attackerUnits : $battleLog->defenderUnits;
        $foes = $isAttacker ? $battleLog->defenderUnits : $battleLog->attackerUnits;
        $result = $this->result($battleLog, $isAttacker, $isWon);
        [$image, $mood] = static::RESULTS[$result];

        $worst = $own->sortByDesc('pivot.losses')->first();
        $building = $battleLog->buildings->sortByDesc('pivot.losses')->first();
        $loot = (int) $battleLog->resources->sum('pivot.losses');
        $side = $isAttacker ? 'attack' : 'defense';
        $isScouted = $result === 'scout_won';

        $values = [
            ':start' => $battleLog->start_name,
            ':end' => $battleLog->end_name,
            ':attacker' => $battleLog->attacker->username,
            ':defender' => $defender,
            ':own' => $this->units($own->sum('pivot.quantity')),
            ':foes' => $this->units($foes->sum('pivot.quantity')),
            ':destroyed' => $this->units($foes->sum('pivot.losses')),
            ':losses' => $this->units($own->sum('pivot.losses')),
            ':worst' => $worst ? "{$this->number($worst->pivot->losses)} × {$worst->translation('name')}" : '',
            ':building' => $building?->translation('name'),
            ':loot' => $this->number($loot),
            ':stock' => $this->number($battleLog->resources->sum('pivot.quantity')),
            ':damage' => $this->number($battleLog->enemy_damage),
            ':health' => $this->number($battleLog->enemy_health),
        ];

        $entries = array_filter([
            'start' => $this->start($battleLog, $isAttacker),
            'contact' => $this->contact($battleLog, $own, $foes, $isAttacker, $isWon, $isScouted),
            'losses' => match (true) {
                $isScouted, $own->isEmpty() => null,
                $own->sum('pivot.losses') > 0 => 'losses.some',
                default => 'losses.none',
            },
            'buildings' => $building?->pivot->losses > 0 ? "buildings.{$side}" : null,
            'loot' => $loot ? "loot.{$side}" : null,
            'result' => "result.{$result}",
            'comment' => "comment.{$mood}",
        ]);

        // The AI only writes in German and English.
        $story = $battleLog->stories->firstWhere('user_id', $user->id)?->texts;

        return [
            'title' => $this->text($battleLog, "title.{$result}", $values),
            'image' => NewsManager::image(match ((int) $battleLog->enemy_type) {
                Enemy::TYPE_SWARM => 'swarm-nest',
                Enemy::TYPE_TITAN => 'titan',
                Enemy::TYPE_CAMPAIGN => "campaign-boss-{$battleLog->enemy_level}",
                default => $image,
            }),
            'mood' => $mood,
            'story' => $story[app()->getLocale()] ?? $story['en'] ?? null,
            'story_image' => NewsManager::image('log-story'),
            'entries' => collect($entries)->map(fn ($key, $phase) => [
                'phase' => $phase,
                'title' => trans("messages.battle_log.phases.{$phase}"),
                'icon' => static::ICONS[$phase],
                'text' => $this->text($battleLog, $key, $values),
            ])->values()->all(),
        ];
    }

    /**
     * @return string
     */
    protected function result(BattleLog $battleLog, $isAttacker, $isWon)
    {
        $suffix = $isWon ? 'won' : 'lost';

        if ($battleLog->enemy_type !== null) {
            return "enemy_{$suffix}";
        }

        if ($battleLog->type == BattleLog::TYPE_SIEGE) {
            return ($isAttacker ? 'siege' : 'guard')."_{$suffix}";
        }

        if ($battleLog->type == BattleLog::TYPE_MOON) {
            return ($isAttacker ? 'moon' : 'moonguard')."_{$suffix}";
        }

        if ($battleLog->type == BattleLog::TYPE_SPACE) {
            return ($isAttacker ? 'space' : 'convoy')."_{$suffix}";
        }

        if ($battleLog->type == BattleLog::TYPE_SCOUT && ($isAttacker || $isWon)) {
            return $isAttacker ? "scout_{$suffix}" : 'scout_caught';
        }

        if ($battleLog->type == BattleLog::TYPE_OCCUPY && $isAttacker && $isWon) {
            return 'occupy_won';
        }

        return ($isAttacker ? 'attack' : 'defense')."_{$suffix}";
    }

    /**
     * How did it begin?
     *
     * @return string
     */
    protected function start(BattleLog $battleLog, $isAttacker)
    {
        $type = $battleLog->enemy_type !== null ? 'enemy' : [
            BattleLog::TYPE_SCOUT => 'scout',
            BattleLog::TYPE_ATTACK => 'attack',
            BattleLog::TYPE_OCCUPY => 'occupy',
            BattleLog::TYPE_SPACE => 'space',
            BattleLog::TYPE_SIEGE => 'siege',
            BattleLog::TYPE_MOON => 'moon',
        ][$battleLog->type];

        return "start.{$type}_".($isAttacker ? 'attack' : 'defense');
    }

    /**
     * How hard was the fight?
     *
     * @return string
     */
    protected function contact(BattleLog $battleLog, Collection $own, Collection $foes, $isAttacker, $isWon, $isScouted)
    {
        if ($isScouted) {
            return 'contact.scouted';
        }

        if ($battleLog->enemy_type !== null) {
            return 'contact.enemy';
        }

        if (! $own->sum('pivot.quantity')) {
            return $isWon ? 'contact.guns' : 'contact.undefended';
        }

        if ($isAttacker && ! $foes->sum('pivot.quantity')) {
            return $own->sum('pivot.losses') ? 'contact.foreign_guns' : 'contact.none';
        }

        if ($isWon) {
            return $this->rate($own) < static::EASY_RATE ? 'contact.easy' : 'contact.hard';
        }

        return $this->rate($foes) < static::EASY_RATE ? 'contact.crushed' : 'contact.close';
    }

    /**
     * Get the share of the lost units.
     *
     * @return float
     */
    protected function rate(Collection $units)
    {
        return $units->sum('pivot.losses') / max(1, $units->sum('pivot.quantity'));
    }

    protected function text(BattleLog $battleLog, $key, array $values)
    {
        $texts = array_values((array) trans("messages.battle_log.{$key}"));

        // The names can not contain a placeholder that is replaced again.
        return strtr($texts[hexdec(substr(md5("{$key}-{$battleLog->id}"), 0, 7)) % count($texts)], $values);
    }

    protected function units($count)
    {
        return trans_choice('messages.battle_log.units', (int) $count, ['count' => $this->number($count)]);
    }

    protected function number($value)
    {
        return Language::number((int) $value);
    }
}
