<?php

namespace App\Game;

use App\Models\Construction;
use App\Models\Moon;
use App\Models\Movement;
use App\Models\Research;
use App\Models\Training;
use App\Models\Upgrade;
use App\Models\UserTechnology;
use Carbon\Carbon;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Finishes the expired constructions, upgrades, trainings, researches and
 * movements without a queue worker. It is called by the scheduler and by the
 * polling of the active players.
 */
class CompletionManager
{
    /**
     * The managers by model. The order is used for the same expiration time.
     *
     * @var string[]
     */
    const MANAGERS = [
        Construction::class => ConstructionManager::class,
        Upgrade::class => UpgradeManager::class,
        Training::class => TrainingManager::class,
        Research::class => ResearchManager::class,
        UserTechnology::class => TechnologyManager::class,
        Moon::class => MoonManager::class,
        Movement::class => MovementManager::class,
    ];

    /**
     * The number of transaction attempts (in case of a deadlock).
     *
     * @var int
     */
    const ATTEMPTS = 3;

    /**
     * The seconds before a failed item is tried again.
     *
     * @var int
     */
    const RETRY_AFTER = 300;

    /**
     * The seconds after the lock is released, if the process has died.
     *
     * @var int
     */
    const LOCK_SECONDS = 120;

    /**
     * @var Cache
     */
    protected $cache;

    /**
     * @var Container
     */
    protected $container;

    /**
     * @var DatabaseManager
     */
    protected $database;

    /**
     * @var ExceptionHandler
     */
    protected $exceptionHandler;

    /**
     * Constructor.
     */
    public function __construct(Cache $cache, Container $container, DatabaseManager $database, ExceptionHandler $exceptionHandler)
    {
        $this->cache = $cache;
        $this->container = $container;
        $this->database = $database;
        $this->exceptionHandler = $exceptionHandler;
    }

    /**
     * Finish the expired items in the order of their expiration time.
     *
     * @param int $limit
     *
     * @return int
     */
    public function finishExpired($limit = 100)
    {
        $items = $this->findExpired($limit);

        if ($items->isEmpty()) {
            return 0;
        }

        $lock = $this->cache->lock('completion-manager', static::LOCK_SECONDS);

        if (! $lock->get()) {
            return 0;
        }

        try {
            return $items->filter(function ($item) {
                return $this->tryFinish($item['model'], $item['id']);
            })->count();
        } finally {
            $lock->release();
        }
    }

    /**
     * Finish an item. The row is locked, so it can not be finished twice.
     *
     * @param string $model
     * @param int    $id
     *
     * @throws Throwable
     *
     * @return bool
     */
    public function finish($model, $id)
    {
        return $this->database->transaction(function () use ($model, $id) {
            $item = $model::whereKey($id)->lockForUpdate()->first();

            if (! $item) {
                return false;
            }

            $this->container->make(static::MANAGERS[$model])->finish($item);

            return true;
        }, static::ATTEMPTS);
    }

    /**
     * Get the seconds until the next expiration.
     *
     * @return int|null
     */
    public function secondsUntilNext()
    {
        $next = (new Collection(array_keys(static::MANAGERS)))
            ->map(function ($model) {
                return $model::where('ended_at', '>', Carbon::now())->min('ended_at');
            })
            ->filter()
            ->min();

        return $next
            ? max(0, (int) Carbon::now()->diffInSeconds(Carbon::parse($next), false))
            : null;
    }

    /**
     * Finish an item, but never let a broken one block the others.
     *
     * @param string $model
     * @param int    $id
     *
     * @return bool
     */
    protected function tryFinish($model, $id)
    {
        $key = $this->failedKey($model, $id);

        if ($this->cache->has($key)) {
            return false;
        }

        try {
            return $this->finish($model, $id);
        } catch (Throwable $e) {
            $this->cache->put($key, true, static::RETRY_AFTER);
            $this->exceptionHandler->report($e);

            return false;
        }
    }

    /**
     * Find the expired items.
     *
     * @param int $limit
     *
     * @return Collection
     */
    protected function findExpired($limit)
    {
        $items = new Collection();

        foreach (array_keys(static::MANAGERS) as $order => $model) {
            $rows = $model::where('ended_at', '<=', Carbon::now())
                ->orderBy('ended_at')
                ->orderBy('id')
                ->limit($limit)
                ->toBase()
                ->get(['id', 'ended_at']);

            foreach ($rows as $row) {
                $items->push([
                    'model' => $model,
                    'id' => $row->id,
                    'sort' => sprintf('%s-%d-%012d', $row->ended_at, $order, $row->id),
                ]);
            }
        }

        return $items->sortBy('sort')->take($limit)->values();
    }

    /**
     * Get the cache key of a failed item.
     *
     * @param string $model
     * @param int    $id
     *
     * @return string
     */
    protected function failedKey($model, $id)
    {
        return 'completion-manager-failed-'.class_basename($model).'-'.$id;
    }
}
