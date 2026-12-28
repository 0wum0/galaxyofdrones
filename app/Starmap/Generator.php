<?php

namespace App\Starmap;

use App\Contracts\Starmap\Generator as GeneratorContract;
use App\Contracts\Starmap\NameGenerator;
use App\Models\Grid;
use App\Models\Planet;
use App\Models\Resource;
use App\Models\Star;
use App\Support\Bounds;
use App\Support\Util;
use Carbon\Carbon;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\DatabaseManager;

class Generator implements GeneratorContract
{
    /**
     * The size.
     *
     * @var int
     */
    const SIZE = 131072;

    /**
     * The scale.
     *
     * @var int
     */
    const SCALE = 65472;

    /**
     * The object count.
     *
     * @var int
     */
    const OBJECT_COUNT = 24576;

    /**
     * The minimum distance.
     *
     * @var int
     */
    const MIN_DISTANCE = 240;

    /**
     * The maximum distance.
     *
     * @var int
     */
    const MAX_DISTANCE = 288;

    /**
     * The arm count.
     *
     * @var int
     */
    const ARM_COUNT = 5;

    /**
     * The arm offset.
     *
     * @var float
     */
    const ARM_OFFSET = 0.8;

    /**
     * The coordinate offset.
     *
     * @var float
     */
    const COORDINATE_OFFSET = 0.02;

    /**
     * The speed.
     *
     * @var int
     */
    const SPEED = 5;

    /**
     * The grid count.
     *
     * @var int
     */
    const GRID_COUNT = 5;

    /**
     * The number of rows inserted by one query.
     *
     * @var int
     */
    const CHUNK_SIZE = 500;

    /**
     * The config repository implementation.
     *
     * @var Repository
     */
    protected $config;

    /**
     * The database manager instance.
     *
     * @var DatabaseManager
     */
    protected $database;

    /**
     * The name generator implementation.
     *
     * @var NameGenerator
     */
    protected $nameGenerator;

    /**
     * The resources.
     *
     * @var \Illuminate\Database\Eloquent\Collection|\App\Models\Resource[]
     */
    protected $resources;

    /**
     * The validated.
     *
     * @var Bounds[]
     */
    protected $validated;

    /**
     * The x coordinate.
     *
     * @var int
     */
    protected $x;

    /**
     * The y coordinate.
     *
     * @var int
     */
    protected $y;

    /**
     * Constructor.
     */
    public function __construct(Repository $config, DatabaseManager $database, NameGenerator $nameGenerator)
    {
        $this->config = $config;
        $this->database = $database;
        $this->nameGenerator = $nameGenerator;
    }

    /**
     * {@inheritdoc}
     */
    public function generate()
    {
        $this->generateObjects($this->total());
    }

    /**
     * {@inheritdoc}
     */
    public function advance($limit)
    {
        $total = $this->total();
        $count = min($limit, $total - $this->count());

        if ($count > 0) {
            $this->generateObjects($count);
        }

        return $this->count() >= $total;
    }

    /**
     * {@inheritdoc}
     */
    public function count()
    {
        return Star::count() + Planet::count();
    }

    /**
     * {@inheritdoc}
     */
    public function total()
    {
        return (int) ceil(static::OBJECT_COUNT * $this->config->get('starmap.density'));
    }

    /**
     * Generate the objects.
     *
     * @param int $count
     *
     * @throws \Exception|\Throwable
     */
    protected function generateObjects($count)
    {
        $this->resources = Resource::all(['id', 'frequency']);

        if (! count($this->resources)) {
            return;
        }

        $this->database->transaction(function () use ($count) {
            $this->loadValidated();

            while ($count > 0) {
                $size = min($count, static::CHUNK_SIZE);
                $this->generateChunk($size);
                $count -= $size;
            }
        });
    }

    /**
     * Generate a chunk of stars and planets.
     *
     * @param int $count
     */
    protected function generateChunk($count)
    {
        $ratio = $this->config->get('starmap.ratio');
        $now = Carbon::now()->toDateTimeString();

        $stars = [];
        $planets = [];

        while (count($stars) + count($planets) < $count) {
            $this->randPosition();

            if (! $this->validate()) {
                continue;
            }

            $object = [
                'x' => $this->x,
                'y' => $this->y,
                'name' => $this->nameGenerator->generate(),
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (Util::randFloat() < $ratio) {
                $stars[] = $object;
            } else {
                $planets[] = $object + [
                    'resource_id' => $this->randResource()->id,
                    'size' => mt_rand(Planet::SIZE_SMALL, Planet::SIZE_LARGE),
                ];
            }
        }

        Star::insert($stars);

        $this->generatePlanets($planets);
    }

    /**
     * Generate the planets with their grids.
     */
    protected function generatePlanets(array $planets)
    {
        $lastId = (int) Planet::max('id');

        Planet::insert($planets);

        foreach (Planet::where('id', '>', $lastId)->get()->chunk(20) as $chunk) {
            Grid::insert(
                $chunk->flatMap(function (Planet $planet) {
                    return $this->planetGrids($planet);
                })->all()
            );
        }
    }

    /**
     * Create the grids of a new planet.
     */
    public function createGrids(Planet $planet)
    {
        Grid::insert($this->planetGrids($planet));
    }

    /**
     * Get the grids of a planet.
     *
     * @return array
     */
    protected function planetGrids(Planet $planet)
    {
        $max = pow(static::GRID_COUNT, 2);
        $indexes = range(0, $max - 1);

        $center = (int) floor($max / 2);
        unset($indexes[$center]);

        $resources = (array) array_rand($indexes, $planet->resource_count);

        $now = $planet->created_at->toDateTimeString();

        $grids = [];
        $i = 0;

        for ($x = 0; $x < static::GRID_COUNT; ++$x) {
            for ($y = 0; $y < static::GRID_COUNT; ++$y) {
                $type = Grid::TYPE_PLAIN;

                if ($i == $center) {
                    $type = Grid::TYPE_CENTRAL;
                } elseif (in_array($i, $resources)) {
                    $type = Grid::TYPE_RESOURCE;
                }

                $grids[] = [
                    'planet_id' => $planet->id,
                    'x' => $x,
                    'y' => $y,
                    'type' => $type,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                ++$i;
            }
        }

        return $grids;
    }

    /**
     * Set a random position in one of the spiral arms.
     */
    protected function randPosition()
    {
        $scale = static::SCALE * $this->config->get('starmap.scale', 1);
        $armDistance = 2 * pi() / static::ARM_COUNT;
        $center = static::SIZE / 2;

        do {
            $distance = pow(Util::randFloat(), 2);
        } while (! $distance);

        $armOffset = $this->randArmOffest() / $distance;
        $squaredArmOffset = pow($armOffset, 2);

        if ($armOffset < 0) {
            $squaredArmOffset = $squaredArmOffset * -1;
        }

        $rotation = $distance * static::SPEED;

        $angle = (int) (Util::randFloat() * 2 * pi() / $armDistance) * $armDistance + $squaredArmOffset + $rotation;

        $this->x = (int) ((cos($angle) * $distance + $this->randCoordinateOffset()) * $scale + $center);
        $this->y = (int) ((sin($angle) * $distance + $this->randCoordinateOffset()) * $scale + $center);
    }

    /**
     * Load the already generated objects.
     */
    protected function loadValidated()
    {
        $this->validated = [];

        foreach ([Star::class, Planet::class] as $model) {
            foreach ($model::query()->toBase()->get(['x', 'y']) as $object) {
                $this->addValidated($object->x, $object->y);
            }
        }
    }

    /**
     * Validate the position. The objects are stored by cells, so only the
     * neighbors need to be checked.
     *
     * @return bool
     */
    protected function validate()
    {
        $cellX = intdiv($this->x, static::MAX_DISTANCE);
        $cellY = intdiv($this->y, static::MAX_DISTANCE);

        for ($x = $cellX - 1; $x <= $cellX + 1; ++$x) {
            for ($y = $cellY - 1; $y <= $cellY + 1; ++$y) {
                foreach ($this->validated["{$x}:{$y}"] ?? [] as $bounds) {
                    if ($bounds->has($this->x, $this->y)) {
                        return false;
                    }
                }
            }
        }

        $this->addValidated($this->x, $this->y);

        return true;
    }

    /**
     * Add a validated object.
     *
     * @param int $x
     * @param int $y
     */
    protected function addValidated($x, $y)
    {
        $distance = $this->randDistance();
        $cell = intdiv($x, static::MAX_DISTANCE).':'.intdiv($y, static::MAX_DISTANCE);

        $this->validated[$cell][] = new Bounds(
            $x - $distance,
            $y - $distance,
            $x + $distance,
            $y + $distance
        );
    }

    /**
     * Get a random resource.
     *
     * @return int
     */
    protected function randResource()
    {
        $resource = null;
        $randFrequency = $this->resources->sum('frequency') * Util::randFloat();

        foreach ($this->resources as $resource) {
            $randFrequency -= $resource->frequency;

            if ($randFrequency < 0) {
                return $resource;
            }
        }

        return $resource;
    }

    /**
     * Get a random distance.
     *
     * @return int
     */
    protected function randDistance()
    {
        return mt_rand(static::MIN_DISTANCE, static::MAX_DISTANCE);
    }

    /**
     * Get a random coordinate offset.
     *
     * @return float
     */
    protected function randCoordinateOffset()
    {
        return Util::randFloat() * static::COORDINATE_OFFSET;
    }

    /**
     * Get a random arm offset.
     *
     * @return float
     */
    protected function randArmOffest()
    {
        return Util::randFloat() * static::ARM_OFFSET - static::ARM_OFFSET / 2;
    }
}
