<?php

namespace App\Game;

use App\Models\AllianceMessage;
use App\Models\ChatMessage;
use App\Models\BattleStory;
use App\Models\ForumPost;
use App\Models\News;
use App\Models\Season;
use App\Models\TeamLog;
use App\Models\User;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Deletes an account with everything that belongs to it. The name of the
 * player disappears from the texts which the others can still read.
 */
class AccountManager
{
    /**
     * A restored backup must not bring back a deleted player.
     */
    const KEEP_DAYS = 90;

    /**
     * Can the player delete the account?
     *
     * @return bool
     */
    public function canDelete(User $user)
    {
        return ! Universe::isSeason() && $user->id !== User::ADMIN_ID && ! $user->is_bot;
    }

    /**
     * Delete the account. The player has to be logged out.
     */
    public function delete(User $user)
    {
        $season = Season::running();

        if ($season && $user->id < Universe::FIRST_BOT_ID) {
            Universe::inSeason($season, function () use ($user) {
                $player = User::where('is_bot', false)->find($user->id);

                if ($player) {
                    DB::transaction(fn () => $this->remove($player));
                }
            });
        }

        DB::transaction(function () use ($user) {
            Season::where('holder_id', $user->id)->update(['holder_id' => null, 'holder_name' => null]);
            Season::where('winner_name', $user->username)->update(['winner_name' => '–']);

            DB::table('password_resets')->where('email', $user->email)->delete();

            $this->remove($user);
        });

        app(PictureManager::class)->forget($user->avatar);
        $this->remember($user);
    }

    /**
     * Delete the players again after a backup has been restored.
     */
    public function repeat()
    {
        foreach ($this->deleted() as [$id, $createdAt]) {
            $user = User::find($id);

            // The number can already belong to another player.
            if ($user && (string) $user->created_at === $createdAt) {
                $this->delete($user);
            }
        }
    }

    /**
     * Remove the player from the current galaxy.
     */
    protected function remove(User $user)
    {
        $this->forgetName($user);

        $user->notifications()->delete();
        AllianceMessage::where('user_id', $user->id)->whereNull('event')->delete();

        if (! Universe::isSeason()) {
            ChatMessage::where('user_id', $user->id)->delete();
        }

        abort_unless($user->delete(), 409);

        // These lines only have the name of the member, the last one is new.
        AllianceMessage::whereNotNull('event')->where('message', $user->username)->update(['message' => '–']);
    }

    /**
     * Remove the name from the texts of the others.
     */
    protected function forgetName(User $user)
    {
        // A list is a text which is translated.
        $name = ['messages.account.deleted_player'];

        News::where('data', 'like', '%"'.$user->username.'"%')->eachById(function (News $news) use ($user, $name) {
            $news->update([
                'data' => array_map(fn ($value) => $value === $user->username ? $name : $value, $news->data),
            ]);
        });

        if (! Universe::isSeason()) {
            // The names in the quotes and in the notes of the team.
            foreach ([[ForumPost::class, 'body', "> {$user->username} ", '> – '], [TeamLog::class, 'text', $user->username, '–']] as [$model, $column, $from, $to]) {
                $model::where($column, 'like', '%'.addcslashes($from, '%_\\').'%')->eachById(fn ($item) => $item->update([
                    $column => str_replace($from, $to, $item->{$column}),
                ]));
            }
        }

        BattleStory::whereNotNull('texts')
            ->whereIn('battle_log_id', fn ($query) => $query->select('id')->from('battle_logs')->where('defender_id', $user->id))
            ->eachById(fn (BattleStory $story) => $story->update([
                'texts' => str_replace($user->username, '–', $story->texts),
            ]));
    }

    /**
     * Remember only the number and the time of the registration.
     */
    protected function remember(User $user)
    {
        Cache::lock('deleted-accounts', 10)->block(5, function () use ($user) {
            $accounts = $this->deleted();
            $accounts[] = [$user->id, (string) $user->created_at, Carbon::now()->timestamp];

            $file = $this->file();

            file_put_contents("{$file}.new", json_encode(array_values($accounts)), LOCK_EX);
            chmod("{$file}.new", 0600);
            rename("{$file}.new", $file);
        });
    }

    /**
     * @return array
     */
    protected function deleted()
    {
        $accounts = json_decode((string) @file_get_contents($this->file()), true) ?: [];

        return array_values(array_filter(
            $accounts, fn ($account) => $account[2] > Carbon::now()->subDays(static::KEEP_DAYS)->timestamp
        ));
    }

    /**
     * @return string
     */
    protected function file()
    {
        return config('game.backup.directory').'/deleted-accounts.json';
    }
}
