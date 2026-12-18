<?php

namespace Tests\Feature;

use App\Models\DevItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DevItemTest extends TestCase
{
    use RefreshDatabase;

    private function actAs(string $role): User
    {
        $u = User::factory()->create(['role' => $role, 'is_active' => true]);
        Sanctum::actingAs($u, ['*']);

        return $u;
    }

    public function test_non_admin_is_forbidden_everywhere(): void
    {
        $this->actAs('manager');
        $item = DevItem::create(['type' => 'bug', 'title' => 'x']);

        $this->getJson('/api/v1/dev-items')->assertForbidden();
        $this->postJson('/api/v1/dev-items', ['type' => 'bug', 'title' => 'y'])->assertForbidden();
        $this->putJson("/api/v1/dev-items/{$item->id}", ['status' => 'resolved'])->assertForbidden();
        $this->deleteJson("/api/v1/dev-items/{$item->id}")->assertForbidden();
        $this->get('/api/v1/dev-items/export')->assertForbidden();
    }

    public function test_admin_can_create_filter_update_and_export(): void
    {
        $admin = $this->actAs('admin');

        $this->postJson('/api/v1/dev-items', [
            'type' => 'bug', 'title' => 'Crash on save', 'description' => 'boom',
            'console_output' => 'TypeError: x', 'priority' => 'high', 'page_url' => '/jobs',
        ])->assertCreated()->assertJsonPath('created_by', $admin->id);
        $this->postJson('/api/v1/dev-items', ['type' => 'feature', 'title' => 'Dark logo'])->assertCreated();
        $this->postJson('/api/v1/dev-items', ['type' => 'nope', 'title' => 'bad'])->assertStatus(422);

        $this->getJson('/api/v1/dev-items?type=bug')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/dev-items?search=crash')->assertJsonCount(1, 'data');

        $bug = DevItem::where('type', 'bug')->first();
        $this->putJson("/api/v1/dev-items/{$bug->id}", ['status' => 'resolved', 'resolution_notes' => 'fixed'])
            ->assertOk();
        $this->assertNotNull($bug->fresh()->resolved_at);

        // export defaults to active items only (the resolved bug is excluded)
        $md = $this->get('/api/v1/dev-items/export')->assertOk()->getContent();
        $this->assertStringContainsString('Dark logo', $md);
        $this->assertStringNotContainsString('Crash on save', $md);
    }

    public function test_pictures_can_be_attached_viewed_and_removed(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $disk = \Illuminate\Support\Facades\Storage::disk('local');
        $item = DevItem::create(['type' => 'bug', 'title' => 'x']);
        $url = "/api/v1/dev-items/{$item->id}/images";
        $png = fn (string $name) => \Illuminate\Http\UploadedFile::fake()->image($name, 20, 10);

        $this->actAs('manager');
        $this->post($url, ['images' => [$png('a.png')]], ['Accept' => 'application/json'])->assertForbidden();

        $this->actAs('admin');
        $this->post($url, ['images' => [$png('a.png'), \Illuminate\Http\UploadedFile::fake()->createWithContent('evil.png', '<script>')]], ['Accept' => 'application/json'])->assertStatus(422);
        $this->assertSame(0, $item->images()->count(), 'a bad file stores nothing');

        $images = $this->post($url, ['images' => [$png('a.png'), $png('b.png')]], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonMissingPath('images.0.file_path')->json('images');
        $this->assertCount(2, $images);
        $this->get("{$url}/{$images[0]['id']}")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->getJson('/api/v1/dev-items')->assertJsonCount(2, 'data.0.images');
        $this->assertStringContainsString("/images/{$images[1]['id']} (b.png)", $this->get('/api/v1/dev-items/export')->getContent());
        $this->post($url, ['images' => array_map(fn ($i) => $png("{$i}.png"), range(1, 9))], ['Accept' => 'application/json'])->assertStatus(422);

        // Only through its own item.
        $other = DevItem::create(['type' => 'bug', 'title' => 'y']);
        $this->getJson("/api/v1/dev-items/{$other->id}/images/{$images[0]['id']}")->assertNotFound();

        $this->deleteJson("{$url}/{$images[0]['id']}")->assertOk()->assertJsonCount(1, 'images');
        $this->assertCount(1, $disk->allFiles('dev_items'));
        $this->deleteJson("/api/v1/dev-items/{$item->id}")->assertOk();
        $this->assertCount(0, $disk->allFiles('dev_items'));
    }
}
