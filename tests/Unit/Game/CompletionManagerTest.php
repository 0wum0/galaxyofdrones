<?php

namespace Tests\Unit\Game;

use App\Game\CompletionManager;
use App\Game\ConstructionManager;
use App\Models\Construction;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class CompletionManagerTest extends TestCase
{
    use DatabaseMigrations;

    public function testFinishesInOrderAndSkipsFailedItems()
    {
        $late = $this->construction(10);
        $broken = $this->construction(30);
        $early = $this->construction(20);
        $running = $this->construction(-60);

        $finished = [];

        $manager = Mockery::mock(ConstructionManager::class);
        $manager->shouldReceive('finish')->andReturnUsing(function (Construction $item) use (&$finished, $broken) {
            if ($item->id === $broken->id) {
                throw new RuntimeException('Broken');
            }

            $finished[] = $item->id;
            $item->delete();
        });

        $this->app->instance(ConstructionManager::class, $manager);

        $completionManager = $this->app->make(CompletionManager::class);

        $this->assertSame(2, $completionManager->finishExpired());
        $this->assertSame([$early->id, $late->id], $finished);
        $this->assertNotNull(Construction::find($broken->id));
        $this->assertNotNull(Construction::find($running->id));

        // The broken item is not tried again immediately.
        $this->assertSame(0, $completionManager->finishExpired());
        $manager->shouldHaveReceived('finish')->times(3);
    }

    public function testItemIsNotFinishedTwice()
    {
        $construction = $this->construction(10);
        $construction->delete();

        $this->assertFalse(
            $this->app->make(CompletionManager::class)->finish(Construction::class, $construction->id)
        );
    }

    protected function construction($expiredSeconds)
    {
        return Construction::factory()->create([
            'ended_at' => Carbon::now()->subSeconds($expiredSeconds),
        ]);
    }
}
