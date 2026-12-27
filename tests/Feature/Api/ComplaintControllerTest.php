<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Complaint;
use App\Models\ComplaintStatusHistory;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Symfony\Component\Uid\Ulid;
use Tests\TestCase;

class ComplaintControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Str::createUlidsNormally();
        auth('api')->forgetUser();
        JWTAuth::unsetToken();

        parent::tearDown();
    }

    public function test_categories_endpoint_returns_only_active_categories(): void
    {
        Category::query()->create([
            'name' => 'Infrastruktur',
            'description' => 'Masalah fasilitas umum.',
            'is_active' => true,
        ]);
        Category::query()->create([
            'name' => 'Nonaktif',
            'description' => 'Kategori yang tidak tersedia.',
            'is_active' => false,
        ]);

        $this->getJson('/api/categories')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Infrastruktur');
    }

    public function test_authenticated_user_can_create_complaint_with_reference_and_initial_status_history(): void
    {
        $user = User::factory()->create();
        $category = Category::query()->create([
            'name' => 'Infrastruktur',
            'description' => 'Masalah fasilitas umum.',
            'is_active' => true,
        ]);
        Str::createUlidsUsing(fn (): Ulid => new Ulid('01HRDBNHHCKNW2AK4Z29SN82T9'));

        $response = $this->withHeaders($this->authorizationHeaders($user))
            ->postJson('/api/complaints', [
                'category_id' => $category->id,
                'title' => 'Lampu jalan mati',
                'description' => 'Lampu di depan gang mati sejak kemarin.',
                'location_text' => 'Jl. Melati, depan Gang 3',
                'latitude' => -6.2,
                'longitude' => 106.816666,
            ]);

        $response->assertCreated()
            ->assertJsonPath('message', 'Pengaduan berhasil dibuat.')
            ->assertJsonPath('data.reference_no', 'LPRIN-01HRDBNHHCKNW2AK4Z29SN82T9')
            ->assertJsonPath('data.category_id', $category->id)
            ->assertJsonPath('data.status', 'submitted');

        $complaint = Complaint::query()->where('reference_no', $response->json('data.reference_no'))->firstOrFail();

        $this->assertModelExists($complaint);
        $this->assertSame($user->id, $complaint->reporter_id);
        $this->assertSame($category->id, $complaint->category_id);
        $this->assertNotNull($complaint->submitted_at);
        $this->assertDatabaseHas('complaint_status_histories', [
            'complaint_id' => $complaint->id,
            'actor_id' => $user->id,
            'from_status' => null,
            'to_status' => 'submitted',
            'note' => 'Pengaduan dibuat.',
            'is_public' => true,
        ]);
        $this->assertSame(1, ComplaintStatusHistory::query()->where('complaint_id', $complaint->id)->count());
    }

    public function test_each_complaint_receives_a_different_reference_number(): void
    {
        $user = User::factory()->create();
        $category = Category::query()->create([
            'name' => 'Infrastruktur',
            'description' => 'Masalah fasilitas umum.',
            'is_active' => true,
        ]);
        Str::createUlidsUsingSequence([
            new Ulid('01HRDBNHHCKNW2AK4Z29SN82T9'),
            new Ulid('01HRDBNHHCKNW2AK4Z29SN82TA'),
        ]);
        $headers = $this->authorizationHeaders($user);

        $firstResponse = $this->withHeaders($headers)
            ->postJson('/api/complaints', $this->validPayload($category));
        $secondResponse = $this->withHeaders($headers)
            ->postJson('/api/complaints', $this->validPayload($category));

        $firstResponse->assertCreated();
        $secondResponse->assertCreated();
        $this->assertNotSame(
            $firstResponse->json('data.reference_no'),
            $secondResponse->json('data.reference_no'),
        );
        $this->assertDatabaseCount('complaints', 2);
    }

    public function test_request_without_authentication_returns_401_and_does_not_create_complaint(): void
    {
        $response = $this->postJson('/api/complaints', []);

        $response->assertUnauthorized();

        $this->assertDatabaseCount('complaints', 0);
        $this->assertDatabaseCount('complaint_status_histories', 0);
    }

    public function test_missing_required_complaint_field_returns_422_without_saving_records(): void
    {
        $user = User::factory()->create();
        $category = Category::query()->create([
            'name' => 'Infrastruktur',
            'description' => 'Masalah fasilitas umum.',
            'is_active' => true,
        ]);

        $response = $this->withHeaders($this->authorizationHeaders($user))
            ->postJson('/api/complaints', [
                'category_id' => $category->id,
                'description' => 'Lampu di depan gang mati sejak kemarin.',
                'location_text' => 'Jl. Melati, depan Gang 3',
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['title'])
            ->assertJsonPath('errors.title.0', 'The title field is required.');

        $this->assertDatabaseCount('complaints', 0);
        $this->assertDatabaseCount('complaint_status_histories', 0);
    }

    public function test_inactive_category_returns_422_without_saving_records(): void
    {
        $user = User::factory()->create();
        $category = Category::query()->create([
            'name' => 'Kategori nonaktif',
            'description' => 'Tidak bisa dipakai.',
            'is_active' => false,
        ]);

        $response = $this->withHeaders($this->authorizationHeaders($user))
            ->postJson('/api/complaints', $this->validPayload($category));

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id']);

        $this->assertDatabaseCount('complaints', 0);
        $this->assertDatabaseCount('complaint_status_histories', 0);
    }

    public function test_coordinates_outside_valid_range_return_422_without_saving_records(): void
    {
        $user = User::factory()->create();
        $category = Category::query()->create([
            'name' => 'Infrastruktur',
            'description' => 'Masalah fasilitas umum.',
            'is_active' => true,
        ]);
        $payload = $this->validPayload($category);
        $payload['latitude'] = 91;
        $payload['longitude'] = -181;

        $response = $this->withHeaders($this->authorizationHeaders($user))
            ->postJson('/api/complaints', $payload);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['latitude', 'longitude']);

        $this->assertDatabaseCount('complaints', 0);
        $this->assertDatabaseCount('complaint_status_histories', 0);
    }

    public function test_non_warga_cannot_create_complaint_and_receives_403(): void
    {
        $adminRole = Role::query()->firstOrCreate(['name' => Role::ADMIN]);
        $admin = User::factory()->create(['role_id' => $adminRole->id]);
        $category = Category::query()->create([
            'name' => 'Infrastruktur',
            'description' => 'Masalah fasilitas umum.',
            'is_active' => true,
        ]);

        $this->withHeaders($this->authorizationHeaders($admin))
            ->postJson('/api/complaints', $this->validPayload($category))
            ->assertForbidden();

        $this->assertDatabaseCount('complaints', 0);
        $this->assertDatabaseCount('complaint_status_histories', 0);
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

    /**
     * @return array<string, int|float|string>
     */
    private function validPayload(Category $category): array
    {
        return [
            'category_id' => $category->id,
            'title' => 'Lampu jalan mati',
            'description' => 'Lampu di depan gang mati sejak kemarin.',
            'location_text' => 'Jl. Melati, depan Gang 3',
            'latitude' => -6.2,
            'longitude' => 106.816666,
        ];
    }
}
