<?php

namespace Tests\Feature\Admin;

use App\Models\Message;
use App\Models\User;
use App\Support\BackupManager;
use Illuminate\Support\Facades\File;

class BackupTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['game.backup.directory' => sys_get_temp_dir().'/galaxy-backup-'.getmypid(), 'game.backup.hour' => 4]);
        File::deleteDirectory(config('game.backup.directory'));

        // The other tests run at the same time.
        config(['app.maintenance' => ['driver' => 'cache', 'store' => 'array']]);

        $this->travelTo('2027-01-10 12:00:00');
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        app()->maintenanceMode()->deactivate();
        File::deleteDirectory(config('game.backup.directory'));

        parent::tearDown();
    }

    public function testRunsDaily()
    {
        $manager = app(BackupManager::class);

        $manager->run();
        $manager->run();
        $this->assertCount(1, $manager->all());

        // Four o'clock in Berlin.
        $this->travelTo('2027-01-11 02:59:00');
        $manager->run();
        $this->assertCount(1, $manager->all());

        $this->travelTo('2027-01-11 03:00:00');
        $manager->run();
        $this->assertCount(2, $manager->all());

        $this->travel(20)->days();
        $manager->run();
        $this->assertCount(1, $manager->all());

        config(['game.backup.is_enabled' => false]);
        $this->travel(2)->days();
        $manager->run();
        $this->assertCount(1, $manager->all());
    }

    public function testRestores()
    {
        $text = "Zeile 1;\nZeile 2; 'Zitat' \\ ü 🚀";
        $message = Message::create(['sender_id' => $this->admin->id, 'recipient_id' => $this->player->id, 'message' => $text]);

        $this->post(route('admin_backups_store'))->assertSessionHas('admin_success');
        $name = app(BackupManager::class)->all()[0]['name'];

        $this->get(route('admin_backups'))->assertOk()->assertSee($name);
        $this->get(route('admin_backups_show', $name))->assertOk()->assertDownload($name);

        $message->update(['message' => 'Anders']);
        $new = User::factory()->create();

        $url = route('admin_backups_restore', $name);
        $this->post($url, ['password' => 'falsch'])->assertSessionHas('admin_error');
        app(BackupManager::class)->run();
        $this->assertModelExists($new);

        $this->post($url, ['password' => 'secret'])->assertSessionHas('admin_success');
        app(BackupManager::class)->run();

        $this->assertSame($text, $message->fresh()->message);
        $this->assertModelMissing($new);
        $this->assertFalse(app()->isDownForMaintenance());
        $this->assertTrue(app(BackupManager::class)->result()['is_restored']);

        // The state before is a backup, too.
        $this->assertContains('before', array_column(app(BackupManager::class)->all(), 'type'));

        $this->delete(route('admin_backups_destroy', $name))->assertSessionHas('admin_success');
        $this->assertNull(app(BackupManager::class)->find($name));
    }

    public function testDamagedFile()
    {
        $manager = app(BackupManager::class);
        $name = $manager->create();
        $file = $manager->find($name);

        $this->assertSame(0600, fileperms($file) & 0777);
        file_put_contents($file, substr(file_get_contents($file), 0, -200));

        $this->post(route('admin_backups_restore', $name), ['password' => 'secret'])->assertSessionHas('admin_error');
        $this->assertNull($manager->job());
        $this->assertNull($manager->find('../../.env'));
        $this->get(route('admin_backups_show', 'laravel.log'))->assertNotFound();

        $this->actingAs($this->player)->get(route('admin_backups'))->assertNotFound();
        $this->get(route('admin_backups_show', $name))->assertNotFound();
    }

    public function testBrokenStatement()
    {
        $manager = app(BackupManager::class);
        $name = $manager->create();

        // The file is complete, but the database refuses it.
        file_put_contents($manager->find($name), gzencode(BackupManager::HEADER."\nDROP TABLE messages;\nINSERT INTO nothing VALUES (1);\n".BackupManager::FOOTER."\n"));

        $manager->request($name);
        $this->travel(1)->minutes();
        $manager->run();

        $this->assertFalse($manager->result()['is_restored']);
        $this->assertFalse(app()->isDownForMaintenance());
        $this->assertSame(0, Message::count());
        $this->assertModelExists($this->player);
    }
}
