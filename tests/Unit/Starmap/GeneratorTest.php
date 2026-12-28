<?php

namespace Tests\Unit\Starmap;

use App\Models\Grid;
use App\Models\Planet;
use App\Models\Resource;
use App\Models\Star;
use App\Starmap\Generator;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class GeneratorTest extends TestCase
{
    use DatabaseMigrations;

    /**
     * @var Config
     */
    protected $config;

    /**
     * @var Generator
     */
    protected $generator;

    /**
     * @throws \Exception|\Throwable
     */
    public function setUp(): void
    {
        parent::setUp();

        $this->config = $this->app->make('config');

        $this->generator = $this->app->make(Generator::class);
    }

    /**
     * @throws \Exception|\Throwable
     */
    public function testGenerate()
    {
        Resource::factory()->create();

        $this->config->set('starmap.density', 0.001);
        $this->config->set('starmap.ratio', 0.2);

        $this->generator->generate();

        $starCount = Star::count();
        $planetCount = Planet::count();

        $this->assertTrue($starCount > 0);
        $this->assertTrue($planetCount > 0);
        $this->assertTrue($planetCount > $starCount);
    }

    /**
     * @throws \Exception|\Throwable
     */
    public function testAdvance()
    {
        Resource::factory()->create();

        $this->config->set('starmap.density', 0.001);

        $this->assertSame(25, $this->generator->total());
        $this->assertFalse($this->generator->advance(10));
        $this->assertSame(10, $this->generator->count());
        $this->assertFalse($this->generator->advance(10));
        $this->assertTrue($this->generator->advance(10));
        $this->assertTrue($this->generator->advance(10));
        $this->assertSame(25, $this->generator->count());

        $planet = Planet::first();

        $this->assertSame(25, $planet->grids()->count());
        $this->assertSame(1, $planet->grids()->where('type', Grid::TYPE_CENTRAL)->count());
        $this->assertSame($planet->resource_count, $planet->grids()->where('type', Grid::TYPE_RESOURCE)->count());
    }
}
