<?php

namespace Tests\Feature;

use App\Models\LoginEvent;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Support\AuthSessions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class LoginSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const WEB_ORIGIN = 'http://localhost:5173';

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::query()->create(['code' => 'p1', 'name' => 'Project One', 'is_active' => true]);
    }

    private function makeUser(string $roleCode, string $email, array $extra = []): User
    {
        $role = Role::query()->firstOrCreate(['code' => $roleCode], ['name' => strtoupper($roleCode)]);
        $user = User::query()->create([
            'name' => $email,
            'email' => $email,
            'password' => 'Secret123',
            'is_active' => true,
            'role_id' => $role->id,
            ...$extra,
        ]);
        $user->projects()->sync([$this->project->id]);

        return $user;
    }

    private function bearer(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'X-Project-Id' => (string) $this->project->id,
            'Accept' => 'application/json',
        ]);
    }

    private function fromIp(string $ip): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    public function test_app_login_issues_an_expiring_token_and_records_the_event(): void
    {
        $this->makeUser(Role::GJ, 'gj@test.local');

        $res = $this->postJson('/api/login', [
            'email' => 'GJ@test.local',
            'password' => 'Secret123',
            'device_name' => 'Android phone',
        ])->assertOk()->assertJsonStructure(['token', 'expires_at', 'user' => ['must_change_password']]);

        $token = PersonalAccessToken::findToken($res->json('token'));
        $this->assertNotNull($token->expires_at);
        $this->assertTrue($token->expires_at->between(now()->addDays(29), now()->addDays(31)));
        $this->assertSame('Android phone', $token->name);
        $this->assertDatabaseHas('login_events', ['email' => 'gj@test.local', 'event' => LoginEvent::SUCCESS, 'client' => 'app']);
    }

    public function test_expired_token_is_rejected(): void
    {
        $user = $this->makeUser(Role::GJ, 'gj@test.local');
        $token = $user->createToken('t', ['*'], now()->subMinute())->plainTextToken;

        $this->bearer($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_account_locks_after_repeated_failures_even_for_the_right_password(): void
    {
        $user = $this->makeUser(Role::GJ, 'gj@test.local');

        for ($i = 1; $i <= 4; $i++) {
            $this->postJson('/api/login', ['email' => 'gj@test.local', 'password' => 'wrong'])->assertStatus(422);
        }
        $this->postJson('/api/login', ['email' => 'gj@test.local', 'password' => 'wrong'])
            ->assertStatus(423)
            ->assertJsonPath('code', 'account_locked');

        $this->fromIp('10.0.0.9')
            ->postJson('/api/login', ['email' => 'gj@test.local', 'password' => 'Secret123'])
            ->assertStatus(423);

        $this->assertTrue($user->fresh()->isLocked());
        $this->assertDatabaseHas('login_events', ['user_id' => $user->id, 'event' => LoginEvent::LOCKED_OUT]);
        $this->assertDatabaseHas('login_events', ['user_id' => $user->id, 'event' => LoginEvent::BLOCKED_LOCKED]);

        $this->travel(16)->minutes();
        $this->fromIp('10.0.0.10')
            ->postJson('/api/login', ['email' => 'gj@test.local', 'password' => 'Secret123'])
            ->assertOk();
        $this->assertSame(0, $user->fresh()->failed_login_attempts);
    }

    public function test_unknown_email_gets_the_same_message_as_a_wrong_password(): void
    {
        $this->makeUser(Role::GJ, 'gj@test.local');

        $unknown = $this->postJson('/api/login', ['email' => 'nobody@test.local', 'password' => 'x'])->assertStatus(422);
        $wrong = $this->postJson('/api/login', ['email' => 'gj@test.local', 'password' => 'x'])->assertStatus(422);

        $this->assertSame($unknown->json('message'), $wrong->json('message'));
    }

    public function test_deactivated_user_loses_access_on_the_next_request(): void
    {
        $user = $this->makeUser(Role::GJ, 'gj@test.local');
        $token = $user->createToken('t')->plainTextToken;
        $this->bearer($token)->getJson('/api/me')->assertOk();

        $user->forceFill(['is_active' => false])->save();

        $this->bearer($token)->getJson('/api/me')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'This account has been deactivated.');
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_forced_password_change_blocks_everything_until_done(): void
    {
        $user = $this->makeUser(Role::GJ, 'gj@test.local', ['must_change_password' => true]);
        $current = $user->createToken('this-phone')->plainTextToken;
        $user->createToken('other-phone');

        $this->bearer($current)->getJson('/api/dashboard')
            ->assertForbidden()
            ->assertJsonPath('code', 'password_change_required');
        $this->bearer($current)->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.must_change_password', true);

        $this->bearer($current)->postJson('/api/auth/password', [
            'current_password' => 'Secret123',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertStatus(422)->assertJsonValidationErrors('password');

        $this->bearer($current)->postJson('/api/auth/password', [
            'current_password' => 'Secret123',
            'password' => 'Better2026x',
            'password_confirmation' => 'Better2026x',
        ])->assertOk()->assertJsonPath('user.must_change_password', false);

        $user->refresh();
        $this->assertFalse($user->must_change_password);
        $this->assertNotNull($user->password_changed_at);
        $this->assertSame(1, $user->tokens()->count(), 'Only the device that changed the password stays signed in.');
        $this->bearer($current)->getJson('/api/me')->assertOk();
    }

    public function test_change_password_requires_the_current_password(): void
    {
        $user = $this->makeUser(Role::GJ, 'gj@test.local');
        $token = $user->createToken('t')->plainTextToken;

        $this->bearer($token)->postJson('/api/auth/password', [
            'current_password' => 'nope',
            'password' => 'Better2026x',
            'password_confirmation' => 'Better2026x',
        ])->assertStatus(422)->assertJsonValidationErrors('current_password');
    }

    public function test_owner_reset_forces_change_unlocks_and_signs_the_user_out(): void
    {
        $owner = $this->makeUser(Role::MC, 'mc@test.local');
        $user = $this->makeUser(Role::GJ, 'gj@test.local', ['locked_until' => now()->addMinutes(10)]);
        $userToken = $user->createToken('phone')->plainTextToken;
        $ownerToken = $owner->createToken('t')->plainTextToken;

        $this->bearer($ownerToken)->patchJson("/api/settings/users/{$user->id}", ['password' => 'short'])
            ->assertStatus(422);

        $this->bearer($ownerToken)->patchJson("/api/settings/users/{$user->id}", ['password' => 'Temp2026pass'])
            ->assertOk()
            ->assertJsonPath('data.must_change_password', true)
            ->assertJsonPath('data.locked_until', null);

        $this->bearer($userToken)->getJson('/api/me')->assertUnauthorized();
        $this->assertDatabaseHas('login_events', ['user_id' => $user->id, 'event' => LoginEvent::PASSWORD_RESET]);

        $this->postJson('/api/login', ['email' => 'gj@test.local', 'password' => 'Temp2026pass'])
            ->assertOk()
            ->assertJsonPath('user.must_change_password', true);
    }

    public function test_new_users_must_change_their_first_password_and_owner_cannot_lock_themselves_out(): void
    {
        $owner = $this->makeUser(Role::MC, 'mc@test.local');
        Role::query()->firstOrCreate(['code' => Role::KS], ['name' => 'KS']);
        $ownerToken = $owner->createToken('t')->plainTextToken;

        $this->bearer($ownerToken)->postJson('/api/settings/users', [
            'name' => 'New Accounts',
            'email' => 'New.Accounts@Test.local',
            'password' => 'Welcome2026',
            'role_code' => Role::KS,
        ])->assertCreated()
            ->assertJsonPath('data.must_change_password', true)
            ->assertJsonPath('data.email', 'new.accounts@test.local');

        $this->bearer($ownerToken)->patchJson("/api/settings/users/{$owner->id}", ['is_active' => false])
            ->assertStatus(422);
        $this->assertTrue($owner->fresh()->is_active);
    }

    public function test_owner_can_sign_a_user_out_everywhere_and_see_login_history(): void
    {
        $owner = $this->makeUser(Role::MC, 'mc@test.local');
        $user = $this->makeUser(Role::GJ, 'gj@test.local');
        $user->createToken('a');
        $user->createToken('b');
        $ownerToken = $owner->createToken('t')->plainTextToken;
        $this->postJson('/api/login', ['email' => 'gj@test.local', 'password' => 'bad'])->assertStatus(422);

        $this->bearer($ownerToken)->postJson("/api/settings/users/{$user->id}/sign-out")->assertOk();
        $this->assertSame(0, $user->tokens()->count());

        $this->bearer($ownerToken)->getJson('/api/settings/login-events?user_id='.$user->id)
            ->assertOk()
            ->assertJsonPath('data.0.event', LoginEvent::SIGNED_OUT_ALL)
            ->assertJsonPath('data.1.event', LoginEvent::FAILED);

        $supervisorToken = $this->makeUser(Role::GJ, 'gj2@test.local')->createToken('t')->plainTextToken;
        $this->bearer($supervisorToken)->getJson('/api/settings/login-events')->assertForbidden();
    }

    public function test_user_can_list_and_revoke_their_own_devices(): void
    {
        $user = $this->makeUser(Role::RM, 'rm@test.local');
        $current = $user->createToken('This phone')->plainTextToken;
        $other = $user->createToken('Old tablet');

        $list = $this->bearer($current)->getJson('/api/auth/sessions')->assertOk()->json('data');
        $this->assertCount(2, $list);
        $this->assertTrue($list[0]['current']);
        $this->assertSame('This phone', $list[0]['device']);

        $this->bearer($current)->deleteJson('/api/auth/sessions/'.$list[0]['id'])->assertStatus(422);
        $this->bearer($current)->deleteJson('/api/auth/sessions/t_'.$other->accessToken->id)->assertOk();
        $this->assertSame(1, $user->tokens()->count());

        $stranger = $this->makeUser(Role::RM, 'rm2@test.local')->createToken('x');
        $this->bearer($current)->deleteJson('/api/auth/sessions/t_'.$stranger->accessToken->id)->assertNotFound();
        $this->assertSame(1, PersonalAccessToken::query()->whereKey($stranger->accessToken->id)->count());

        $user->createToken('another');
        $this->bearer($current)->postJson('/api/auth/sessions/revoke-others')->assertOk();
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_web_login_uses_a_session_cookie_instead_of_returning_a_token(): void
    {
        $this->makeUser(Role::KS, 'ks@test.local');

        $res = $this->withHeaders(['Origin' => self::WEB_ORIGIN, 'Referer' => self::WEB_ORIGIN.'/login'])
            ->postJson('/api/login', ['email' => 'ks@test.local', 'password' => 'Secret123'])
            ->assertOk()
            ->assertJsonMissingPath('token');

        $res->assertCookie(config('session.cookie'));
        $this->assertDatabaseHas('login_events', ['email' => 'ks@test.local', 'event' => LoginEvent::SUCCESS, 'client' => 'web']);
    }

    public function test_web_session_expires_after_the_absolute_limit_or_when_revoked(): void
    {
        $user = $this->makeUser(Role::KS, 'ks@test.local');
        $web = ['Origin' => self::WEB_ORIGIN, 'Referer' => self::WEB_ORIGIN.'/'];

        $this->actingAs($user, 'web')
            ->withSession(['auth_at' => now()->getTimestamp(), 'auth_epoch' => 0])
            ->withHeaders($web)
            ->getJson('/api/me')
            ->assertOk();

        $this->actingAs($user, 'web')
            ->withSession(['auth_at' => now()->subHours(13)->getTimestamp(), 'auth_epoch' => 0])
            ->withHeaders($web)
            ->getJson('/api/me')
            ->assertUnauthorized();

        AuthSessions::revokeAll($user);

        $this->actingAs($user->fresh(), 'web')
            ->withSession(['auth_at' => now()->getTimestamp(), 'auth_epoch' => 0])
            ->withHeaders($web)
            ->getJson('/api/me')
            ->assertUnauthorized();
    }
}
