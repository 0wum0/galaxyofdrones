<?php

/*
 * Prepares a galaxy with one player who is always signed in. It is only for
 * the pictures of ios-game.yml, which runs it in a copy of the project.
 */

if (getenv('CI') !== 'true') {
    exit("This would open the game for everybody.\n");
}

require getcwd().'/vendor/autoload.php';

$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$user = App\Models\User::first();
$planet = App\Models\Planet::findFreeCapital();

Illuminate\Support\Facades\DB::transaction(fn () => app(App\Game\StartManager::class)->start($user, $planet));

foreach (App\Models\Grid::where('planet_id', $planet->id)->get() as $i => $grid) {
    $building = [App\Models\Grid::TYPE_RESOURCE => 2, App\Models\Grid::TYPE_CENTRAL => 1][$grid->type] ?? 3 + $i % 8;
    $grid->forceFill(['building_id' => $building, 'level' => 3 + $i % 6])->saveQuietly();
}

$user->forceFill(['tutorial_step' => 100, 'is_tutorial_hidden' => true, 'login_bonus_on' => now(), 'locale' => 'de', 'experience' => 5000])->saveQuietly();

$file = 'app/Http/Middleware/Authenticate.php';
file_put_contents($file, str_replace("class Authenticate extends Middleware\n{\n", <<<'PHP'
class Authenticate extends Middleware
{
    public function handle($request, \Closure $next, ...$guards)
    {
        auth()->guard('web')->check() || auth()->guard('web')->loginUsingId(1);

        return $request->is('/') && is_file(storage_path('starmap')) ? redirect('/starmap') : parent::handle($request, $next, ...$guards);
    }


PHP, file_get_contents($file)));
