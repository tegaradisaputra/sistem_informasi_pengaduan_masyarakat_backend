<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

class CategoryControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        auth('api')->forgetUser();
        JWTAuth::unsetToken();

        parent::tearDown();
    }

    public function test_authenticated_user_can_list_only_active_categories(): void
    {
        $user = User::factory()->create();
        Category::query()->create([
            'name' => 'Infrastruktur',
            'description' => 'Masalah fasilitas umum.',
            'is_active' => true,
        ]);
        Category::query()->create([
            'name' => 'Arsip Lama',
            'description' => 'Sudah tidak dipakai.',
            'is_active' => false,
        ]);

        $response = $this->withHeaders($this->authorizationHeaders($user))
            ->getJson('/api/categories');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Infrastruktur');
    }

    public function test_unauthenticated_user_cannot_list_categories(): void
    {
        $this->getJson('/api/categories')->assertUnauthorized();
    }

    public function test_admin_can_list_create_update_and_deactivate_categories(): void
    {
        $adminRole = Role::query()->firstOrCreate(['name' => Role::ADMIN]);
        $admin = User::factory()->create(['role_id' => $adminRole->id]);
        $headers = $this->authorizationHeaders($admin);

        $createResponse = $this->withHeaders($headers)
            ->postJson('/api/admin/categories', [
                'name' => 'Kebersihan',
                'description' => 'Sampah dan drainase.',
            ]);

        $createResponse->assertCreated()
            ->assertJsonPath('data.name', 'Kebersihan')
            ->assertJsonPath('data.is_active', true);

        $categoryId = $createResponse->json('data.id');

        $this->withHeaders($headers)
            ->patchJson("/api/admin/categories/{$categoryId}", [
                'name' => 'Kebersihan Lingkungan',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Kebersihan Lingkungan');

        $this->withHeaders($headers)
            ->deleteJson("/api/admin/categories/{$categoryId}")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('categories', [
            'id' => $categoryId,
            'name' => 'Kebersihan Lingkungan',
            'is_active' => false,
            'deleted_at' => null,
        ]);

        $this->withHeaders($headers)
            ->getJson('/api/admin/categories')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.is_active', false);
    }

    public function test_non_admin_cannot_manage_categories(): void
    {
        $warga = User::factory()->create();
        $category = Category::query()->create([
            'name' => 'Infrastruktur',
            'description' => 'Masalah fasilitas umum.',
            'is_active' => true,
        ]);
        $headers = $this->authorizationHeaders($warga);

        $this->withHeaders($headers)->getJson('/api/admin/categories')->assertForbidden();
        $this->withHeaders($headers)->postJson('/api/admin/categories', [
            'name' => 'Baru',
            'description' => 'Deskripsi.',
        ])->assertForbidden();
        $this->withHeaders($headers)->patchJson("/api/admin/categories/{$category->id}", [
            'name' => 'Ubah',
        ])->assertForbidden();
        $this->withHeaders($headers)->deleteJson("/api/admin/categories/{$category->id}")->assertForbidden();
    }

    public function test_create_category_requires_name_and_description(): void
    {
        $adminRole = Role::query()->firstOrCreate(['name' => Role::ADMIN]);
        $admin = User::factory()->create(['role_id' => $adminRole->id]);

        $this->withHeaders($this->authorizationHeaders($admin))
            ->postJson('/api/admin/categories', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'description']);
    }

    /**
     * @return array<string, string>
     */
    private function authorizationHeaders(User $user): array
    {
        $token = auth('api')->login($user);
        auth('api')->forgetUser();
        JWTAuth::unsetToken();

        return ['Authorization' => "Bearer {$token}"];
    }
}
