<?php

namespace Tests\Feature\Web;

use App\Models\Star;
use App\Starmap\RenderSlot;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class TileTest extends TestCase
{
    use DatabaseMigrations;

    /**
     * @var string
     */
    protected $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/tile-'.uniqid();

        config(['starmap.absolute_dir' => $this->dir]);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->dir);

        parent::tearDown();
    }

    public function testShow()
    {
        Star::factory()->create(['x' => 100, 'y' => 100]);

        $content = $this->get('/tile/9/0/0.png')
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'image/png')
            ->getContent();

        $this->assertSame(256, getimagesizefromstring($content)[0]);
        $this->assertStringEqualsFile("{$this->dir}/9/0/0.png", $content);
    }

    public function testEmptyTileIsNotStored()
    {
        $content = $this->get('/tile/9/5/5.png')->assertStatus(200)->getContent();

        $this->assertSame(1, getimagesizefromstring($content)[0]);
        $this->assertFileDoesNotExist("{$this->dir}/9/5/5.png");
    }

    public function testWaitsWhenManyTilesArePainted()
    {
        $slots = [];

        for ($i = 0; $i < RenderSlot::COUNT; ++$i) {
            $slots[] = RenderSlot::acquire();
        }

        $this->get('/tile/9/0/0.png')->assertStatus(503)->assertHeader('Retry-After', '1');

        fclose($slots[0]);

        $this->get('/tile/9/0/0.png')->assertStatus(200);
    }

    public function testInvalidTile()
    {
        $this->get('/tile/0/1/0.png')->assertStatus(404);
        $this->get('/tile/9/512/0.png')->assertStatus(404);
    }
}
