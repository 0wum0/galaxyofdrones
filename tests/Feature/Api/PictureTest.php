<?php

namespace Tests\Feature\Api;

use App\Game\AllianceManager;
use App\Game\PictureManager;
use App\Models\Alliance;
use App\Models\TeamLog;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class PictureTest extends AdminTestCase
{
    public function testAvatar()
    {
        Passport::actingAs($this->player);

        $this->postJson('/api/picture', ['preset' => 'avatar-robot'])->assertOk()->assertJsonPath('picture', 'avatar-robot');
        $this->assertStringContainsString('avatar-robot', $this->player->fresh()->avatar());

        // Unknown names are the default picture.
        $this->postJson('/api/picture', ['preset' => '../../.env'])->assertOk()->assertJsonPath('picture', null);

        $name = $this->post('/api/picture', ['image' => UploadedFile::fake()->image('a.png', 700, 300)], ['Accept' => 'application/json'])->assertOk()->json('picture');
        $this->assertMatchesRegularExpression('/^own-[a-z0-9]{32}$/', $name);
        $this->assertSame([256, 256, IMAGETYPE_JPEG], array_slice(getimagesize(PictureManager::path($name)), 0, 3));
        $this->get("/bild/{$name}.jpg")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/bild/own-'.str_repeat('a', 32).'.jpg')->assertNotFound();

        foreach ([UploadedFile::fake()->create('a.php', 5), UploadedFile::fake()->createWithContent('a.jpg', '<?php echo 1;'), UploadedFile::fake()->image('a.jpg', 10, 10)] as $file) {
            $this->post('/api/picture', ['image' => $file], ['Accept' => 'application/json'])->assertStatus(422);
        }

        // The old file is deleted.
        $this->postJson('/api/picture', ['preset' => 'avatar-alien'])->assertOk();
        $this->assertFileDoesNotExist(PictureManager::path($name));
    }

    public function testLogoAndReset()
    {
        $other = $this->start(User::factory()->create(['username' => 'anna']), 1100);
        $other->update(['energy' => 9000]);
        app(AllianceManager::class)->create($other->fresh(), ['name' => 'Bund', 'tag' => 'BU', 'description' => '', 'is_open' => true]);
        $alliance = Alliance::first();

        Passport::actingAs($this->player->fresh());
        $this->postJson('/api/alliance/logo', ['preset' => 'emblem-wolf'])->assertForbidden();
        $this->deleteJson("/api/picture/alliance/{$alliance->id}")->assertForbidden();

        Passport::actingAs($other->fresh());
        $this->postJson('/api/alliance/logo', ['preset' => 'emblem-wolf'])->assertOk();
        $this->assertSame('emblem-wolf', $alliance->fresh()->logo);

        $this->player->forceFill(['role' => 'moderator'])->save();
        Passport::actingAs($this->player->fresh());
        $this->deleteJson('/api/picture/user/anna')->assertOk();
        $this->deleteJson("/api/picture/alliance/{$alliance->id}")->assertOk();
        $this->assertNull($alliance->fresh()->logo);
        $this->assertSame(2, TeamLog::where('action', 'picture')->count());

        Passport::actingAs($other->fresh());
        $this->post('/api/picture', ['image' => UploadedFile::fake()->image('a.png', 300, 300)], ['Accept' => 'application/json'])->assertStatus(422);
        $this->postJson('/api/picture', ['preset' => 'avatar-robot'])->assertOk();
    }
}
