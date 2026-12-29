<?php

namespace App\Http\Controllers\Api;

use App\Game\FleetManager;
use App\Game\MovementManager;
use App\Game\PresetManager;
use App\Game\StorageManager;
use App\Game\TechnologyManager;
use App\Http\Controllers\Controller;
use App\Models\Building;
use App\Models\Grid;
use App\Models\Planet;
use App\Models\Resource;
use App\Models\Unit;
use App\Transformers\PlanetTransformer;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class MovementController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Show the ships and the resources of all own planets, the nearest one
     * first, so the player can choose where the fleet starts.
     *
     * @return array
     */
    public function origins(Planet $planet, PlanetTransformer $transformer, PresetManager $presetManager)
    {
        $user = auth()->user()->fresh();

        return [
            'planets' => $user->planets()->with('populations', 'stocks')->whereKeyNot($planet->id)->get()
                ->map(fn (Planet $origin) => $transformer->origin($origin->setRelation('user', $user), $planet))
                ->sortBy('travel_time')
                ->values(),
            'presets' => $presetManager->all($user),
        ];
    }

    /**
     * Store a newly created movement in storage.
     *
     * @throws \Exception|\Throwable
     *
     * @return mixed|\Illuminate\Http\Response
     */
    public function storeScout(Planet $planet, MovementManager $movementManager, StorageManager $storageManager)
    {
        $this->authorize('hostile', $planet);
        $this->chooseOrigin($planet);

        $quantity = $this->quantity();
        $unit = $this->unit(Unit::TYPE_SCOUT);

        if (! $storageManager->hasPopulation(auth()->user()->current, $unit, $quantity)) {
            throw new BadRequestHttpException();
        }

        $hasPost = request()->boolean('has_post');

        DB::transaction(function () use ($planet, $unit, $quantity, $hasPost, $movementManager) {
            $movementManager->createScout(
                $planet, $unit, $quantity, $hasPost
            );
        });
    }

    /**
     * Store a newly created movement in storage.
     *
     * @throws \Exception|\Throwable
     *
     * @return mixed|\Illuminate\Http\Response
     */
    public function storeAttack(Planet $planet, MovementManager $movementManager, StorageManager $storageManager)
    {
        $this->authorize('hostile', $planet);
        $this->chooseOrigin($planet);

        $quantities = $this->quantities();

        $units = Unit::findAllByIdsAndTypes($quantities->keys(), [
            Unit::TYPE_FIGHTER, Unit::TYPE_HEAVY_FIGHTER,
        ]);

        foreach ($units as $unit) {
            if (! $storageManager->hasPopulation(auth()->user()->current, $unit, $quantities->get($unit->id))) {
                throw new BadRequestHttpException();
            }
        }

        DB::transaction(function () use ($planet, $units, $quantities, $movementManager) {
            $movementManager->createAttack(
                $planet, $units, $quantities
            );
        });
    }

    /**
     * Store a newly created movement in storage.
     *
     * @throws \Exception|\Throwable
     *
     * @return mixed|\Illuminate\Http\Response
     */
    public function storeOccupy(Planet $planet, MovementManager $movementManager, StorageManager $storageManager)
    {
        $this->authorize('hostile', $planet);
        $this->chooseOrigin($planet);

        /** @var \App\Models\User $user */
        $user = auth()->user();

        if (! $user->canOccupy($planet)) {
            throw new BadRequestHttpException();
        }

        $unit = Unit::findByType(Unit::TYPE_SETTLER);

        if (! $storageManager->hasPopulation(auth()->user()->current, $unit, config('game.planet.settler_count'))) {
            throw new BadRequestHttpException();
        }

        DB::transaction(function () use ($planet, $unit, $movementManager) {
            $movementManager->createOccupy(
                $planet, $unit
            );
        });
    }

    /**
     * Store a newly created movement in storage.
     *
     * @throws \Exception|\Throwable
     *
     * @return mixed|\Illuminate\Http\Response
     */
    public function storeSupport(Planet $planet, MovementManager $movementManager, StorageManager $storageManager)
    {
        $this->authorize('support', $planet);
        $this->chooseOrigin($planet);

        $quantities = $this->quantities();
        $units = Unit::findAllByIds($quantities->keys());

        foreach ($units as $unit) {
            if (! $storageManager->hasPopulation(auth()->user()->current, $unit, $quantities->get($unit->id))) {
                throw new BadRequestHttpException();
            }
        }

        DB::transaction(function () use ($planet, $units, $quantities, $movementManager) {
            $movementManager->createSupport(
                $planet, $units, $quantities
            );
        });
    }

    /**
     * Store a newly created movement in storage.
     *
     * @throws \Exception|\Throwable
     *
     * @return mixed|\Illuminate\Http\Response
     */
    public function storeTransport(Planet $planet, MovementManager $movementManager, StorageManager $storageManager)
    {
        $this->authorize('support', $planet);
        $this->chooseOrigin($planet);

        $quantities = $this->quantities();
        $unit = app(TechnologyManager::class)->tune(auth()->user(), $this->unit(Unit::TYPE_TRANSPORTER));

        $quantity = ceil(
            $quantities->sum() / $unit->capacity
        );

        if (! $storageManager->hasPopulation(auth()->user()->current, $unit, $quantity)) {
            throw new BadRequestHttpException();
        }

        $escort = $this->escort($storageManager);
        $resources = Resource::findAllByIds($quantities->keys());

        foreach ($resources as $resource) {
            if (! $storageManager->hasStock(auth()->user()->current, $resource, $quantities->get($resource->id))) {
                throw new BadRequestHttpException();
            }
        }

        DB::transaction(function () use ($planet, $unit, $resources, $quantity, $quantities, $escort, $movementManager) {
            $movementManager->createTransport(
                $planet, $unit, $resources, $quantity, $quantities, $escort
            );
        });
    }

    /**
     * Store a newly created movement in storage.
     *
     * @throws \Exception|\Throwable
     *
     * @return mixed|\Illuminate\Http\Response
     */
    public function storeTrade(Grid $grid, MovementManager $movementManager, StorageManager $storageManager)
    {
        $this->authorize('friendly', $grid->planet);
        $this->authorize('building', [$grid->building, Building::TYPE_TRADER]);

        $quantities = $this->quantities();
        $unit = app(TechnologyManager::class)->tune(auth()->user(), $this->unit(Unit::TYPE_TRANSPORTER));

        $quantity = ceil(
            $quantities->sum() / $unit->capacity
        );

        if (! $storageManager->hasPopulation(auth()->user()->current, $unit, $quantity)) {
            throw new BadRequestHttpException();
        }

        $escort = $this->escort($storageManager);
        $resources = Resource::findAllByIds($quantities->keys());

        foreach ($resources as $resource) {
            if (! $storageManager->hasStock(auth()->user()->current, $resource, $quantities->get($resource->id), true)) {
                throw new BadRequestHttpException();
            }
        }

        $grid->building->applyModifiers([
            'level' => $grid->level,
        ]);

        DB::transaction(function () use ($grid, $unit, $resources, $quantity, $quantities, $escort, $movementManager) {
            if ($grid->planet->isCapital()) {
                $movementManager->createCapitalTrade(
                    $resources, $quantities
                );
            } else {
                $movementManager->createTrade(
                    $grid->building, $unit, $resources, $quantity, $quantities, $escort
                );
            }
        });
    }

    /**
     * Store a newly created movement in storage.
     *
     * @throws \Exception|\Throwable
     *
     * @return mixed|\Illuminate\Http\Response
     */
    public function storePatrol(Grid $grid, MovementManager $movementManager, StorageManager $storageManager)
    {
        $this->authorize('friendly', $grid->planet);
        $this->authorize('building', [$grid->building, Building::TYPE_TRADER]);

        $quantities = $this->quantities();
        $units = Unit::findAllByIds($quantities->keys());

        foreach ($units as $unit) {
            if (! $storageManager->hasPopulation(auth()->user()->current, $unit, $quantities->get($unit->id), true)) {
                throw new BadRequestHttpException();
            }
        }

        $grid->building->applyModifiers([
            'level' => $grid->level,
        ]);

        DB::transaction(function () use ($grid, $units, $quantities, $movementManager) {
            if ($grid->planet->isCapital()) {
                $movementManager->createCapitalPatrol(
                    $units, $quantities
                );
            } else {
                $movementManager->createPatrol(
                    $grid->building, $units, $quantities
                );
            }
        });
    }

    /**
     * The fleet can start from every own planet, not only from the current one.
     * The player stays on the current planet.
     */
    protected function chooseOrigin(Planet $target)
    {
        $data = request()->validate(['planet_id' => 'nullable|integer']);

        /** @var \App\Models\User $user */
        $user = auth()->user();
        $id = (int) ($data['planet_id'] ?? $user->current_id);

        if ($id === (int) $target->id) {
            throw new BadRequestHttpException();
        }

        if ($id !== (int) $user->current_id) {
            $user->setRelation('current', $user->planets()->findOrFail($id));
        }
    }

    /**
     * Get the chosen unit of the type, the first one is the default.
     *
     * @return Unit
     */
    protected function unit($type)
    {
        $id = (int) request('unit_id');

        return $id
            ? Unit::where('type', $type)->findOrFail($id)
            : Unit::findByType($type);
    }

    /**
     * Get the combat ships which protect the transporters.
     *
     * @return \Illuminate\Support\Collection|int[]
     */
    protected function escort(StorageManager $storageManager)
    {
        $data = request()->validate(['escort' => 'nullable|array', 'escort.*' => 'nullable|integer|min:0']);
        $escort = collect($data['escort'] ?? [])->map(fn ($quantity) => (int) $quantity)->filter();

        if ($escort->isEmpty()) {
            return $escort;
        }

        $units = Unit::findAllByIds($escort->keys());

        if ($units->count() != $escort->count()) {
            throw new BadRequestHttpException();
        }

        foreach ($units as $unit) {
            if (! in_array($unit->type, FleetManager::COMBAT_TYPES)
                || ! $storageManager->hasPopulation(auth()->user()->current, $unit, $escort->get($unit->id))) {
                throw new BadRequestHttpException();
            }
        }

        return $escort;
    }
}
