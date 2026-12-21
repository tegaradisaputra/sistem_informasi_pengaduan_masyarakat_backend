<?php

namespace Tests\Feature\Auth;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private Role $role;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->role = Role::query()->create(['name' => Role::WARGA]);

        $this->user = User::factory()->create([
            'role_id' => $this->role->id,
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'secret123',
            'is_active' => true,
        ]);
    }

    public function test_user_can_login_with_valid_credentials(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => 'budi@example.com',
            'password' => 'secret123',
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'access_token',
                'token_type',
                'expires_in',
                'user' => [
                    'id',
                    'name',
                    'email',
                    'role' => ['id', 'name'],
                ],
            ])
            ->assertJson([
                'token_type' => 'Bearer',
                'expires_in' => config('jwt.ttl') * 60,
                'user' => [
                    'id' => $this->user->id,
                    'name' => 'Budi Santoso',
                    'email' => 'budi@example.com',
                    'role' => [
                        'id' => $this->role->id,
                        'name' => 'warga',
                    ],
                ],
            ])
            ->assertJsonMissingPath('user.password');

        $token = $response->json('access_token');
        $this->assertNotEmpty($token);

        $payload = JWTAuth::setToken($token)->getPayload();
        $this->assertSame((string) $this->user->id, $payload->get('sub'));
        $this->assertSame('warga', $payload->get('role'));
    }

    public function test_user_cannot_login_with_wrong_password(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => 'budi@example.com',
            'password' => 'wrong-password',
        ]);

        $response->assertUnauthorized()
            ->assertJson([
                'message' => 'Invalid email or password',
            ]);
    }

    public function test_user_cannot_login_with_nonexistent_email(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => 'unknown@example.com',
            'password' => 'secret123',
        ]);

        $response->assertUnauthorized()
            ->assertJson([
                'message' => 'Invalid email or password',
            ]);
    }

    public function test_login_validates_required_fields_and_email_format(): void
    {
        $this->postJson('/api/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);

        $this->postJson('/api/auth/login', [
            'email' => 'not-an-email',
            'password' => 'secret123',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_inactive_user_cannot_login(): void
    {
        $this->user->update(['is_active' => false]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'budi@example.com',
            'password' => 'secret123',
        ]);

        $response->assertForbidden()
            ->assertJson([
                'message' => 'Account is inactive.',
            ])
            ->assertJsonMissingPath('access_token');
    }

    public function test_soft_deleted_user_cannot_login(): void
    {
        $this->user->delete();

        $response = $this->postJson('/api/auth/login', [
            'email' => 'budi@example.com',
            'password' => 'secret123',
        ]);

        $response->assertUnauthorized()
            ->assertJson([
                'message' => 'Invalid email or password',
            ]);
    }

    public function test_authenticated_user_can_fetch_profile_with_bearer_token(): void
    {
        $token = auth('api')->login($this->user);
        $this->resetJwtGuard();

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/auth/me');

        $response->assertOk()
            ->assertJson([
                'user' => [
                    'id' => $this->user->id,
                    'name' => 'Budi Santoso',
                    'email' => 'budi@example.com',
                    'role' => [
                        'id' => $this->role->id,
                        'name' => 'warga',
                    ],
                ],
            ]);
    }

    public function test_unauthenticated_user_cannot_access_me_endpoint(): void
    {
        $this->getJson('/api/auth/me')
            ->assertUnauthorized();
    }

    public function test_authenticated_user_can_refresh_token(): void
    {
        $token = auth('api')->login($this->user);
        $this->resetJwtGuard();

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/auth/refresh');

        $response->assertOk()
            ->assertJsonStructure([
                'access_token',
                'token_type',
                'expires_in',
                'user' => [
                    'id',
                    'name',
                    'email',
                    'role' => ['id', 'name'],
                ],
            ])
            ->assertJson([
                'token_type' => 'Bearer',
                'user' => [
                    'id' => $this->user->id,
                    'role' => [
                        'id' => $this->role->id,
                        'name' => 'warga',
                    ],
                ],
            ]);

        $newToken = $response->json('access_token');
        $this->assertNotEmpty($newToken);
        $this->assertNotSame($token, $newToken);
    }

    public function test_authenticated_user_can_logout_and_invalidate_token(): void
    {
        $token = auth('api')->login($this->user);
        $this->resetJwtGuard();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/auth/logout')
            ->assertOk()
            ->assertJson([
                'message' => 'Logged out.',
            ]);

        $this->resetJwtGuard();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/auth/me')
            ->assertUnauthorized();
    }

    private function resetJwtGuard(): void
    {
        auth('api')->forgetUser();
        JWTAuth::unsetToken();
    }
}
