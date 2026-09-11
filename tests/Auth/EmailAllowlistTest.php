<?php

namespace Tests\Auth;

use BookStack\Access\EmailAllowlist;
use BookStack\Users\Models\User;
use Laravel\Socialite\Contracts\Factory;
use Laravel\Socialite\Contracts\Provider;
use Mockery;
use Tests\Api\TestsApi;
use Tests\TestCase;

class EmailAllowlistTest extends TestCase
{
    use TestsApi;

    public function test_allowlist_matching()
    {
        $allowlist = new EmailAllowlist(" Jane@Example.com; @example.org\n*@example.net ");

        $this->assertTrue($allowlist->isActive());
        $this->assertTrue($allowlist->allows('jane@example.com'));
        $this->assertTrue($allowlist->allows('JANE@EXAMPLE.COM'));
        $this->assertTrue($allowlist->allows('anyone@example.org'));
        $this->assertTrue($allowlist->allows('anyone@example.net'));
        $this->assertFalse($allowlist->allows('john@example.com'));
        $this->assertFalse($allowlist->allows('jane@example.com.evil.com'));
        $this->assertFalse($allowlist->allows('anyone@sub.example.org'));
        $this->assertFalse($allowlist->allows('@example.org'));
        $this->assertFalse($allowlist->allows(''));
        $this->assertFalse($allowlist->allows(null));
    }

    public function test_empty_allowlist_allows_everything()
    {
        $allowlist = new EmailAllowlist('  ,  ');

        $this->assertFalse($allowlist->isActive());
        $this->assertTrue($allowlist->allows('anyone@example.com'));
    }

    public function test_login_permitted_for_allowed_email()
    {
        config()->set('auth.email_allowlist', 'admin@admin.com');

        $this->post('/login', ['email' => 'admin@admin.com', 'password' => 'password'])->assertRedirect('/');
        $this->assertTrue(auth()->check());
    }

    public function test_login_prevented_for_email_not_in_allowlist()
    {
        config()->set('auth.email_allowlist', 'someone@example.com');

        $resp = $this->post('/login', ['email' => 'admin@admin.com', 'password' => 'password']);
        $resp->assertRedirect('/login');

        $this->assertFalse(auth()->check());
        $this->followRedirects($resp)->assertSee('That email address does not have access to this application');
    }

    public function test_existing_session_ended_when_email_not_in_allowlist()
    {
        $editor = $this->users->editor();
        $this->actingAs($editor)->get('/')->assertOk();

        config()->set('auth.email_allowlist', 'someone@example.com');

        $this->get('/')->assertRedirect('/login');
        $this->assertFalse(auth()->check());
    }

    public function test_api_access_prevented_when_email_not_in_allowlist()
    {
        $this->actingAsApiEditor()->get('/api/books')->assertOk();

        config()->set('auth.email_allowlist', 'someone@example.com');

        $resp = $this->actingAsApiEditor()->get('/api/books');
        $resp->assertStatus(403);
        $resp->assertJson($this->errorResponse('That email address does not have access to this application', 403));
    }

    public function test_registration_prevented_for_email_not_in_allowlist()
    {
        $this->setSettings(['registration-enabled' => 'true']);
        config()->set('auth.email_allowlist', 'someone@example.com');
        $user = User::factory()->make();

        $resp = $this->post('/register', $user->only('password', 'name', 'email'));
        $resp->assertRedirect('/login');

        $this->assertDatabaseMissing('users', ['email' => $user->email]);
    }

    public function test_registration_permitted_for_email_in_allowlist()
    {
        $this->setSettings(['registration-enabled' => 'true']);
        $user = User::factory()->make();
        config()->set('auth.email_allowlist', $user->email);

        $this->post('/register', $user->only('password', 'name', 'email'))->assertRedirect('/');

        $this->assertDatabaseHas('users', ['email' => $user->email]);
    }

    public function test_social_auto_registration_prevented_for_email_not_in_allowlist()
    {
        config([
            'services.google.client_id' => 'abc123', 'services.google.client_secret' => '123abc',
            'services.google.auto_register' => true,
            'auth.email_allowlist' => 'someone@example.com',
        ]);

        $user = User::factory()->make();
        $mockSocialite = $this->mock(Factory::class);
        $mockSocialDriver = Mockery::mock(Provider::class);
        $mockSocialUser = Mockery::mock(\Laravel\Socialite\Contracts\User::class);

        $mockSocialUser->shouldReceive('getId')->andReturn(1);
        $mockSocialUser->shouldReceive('getEmail')->andReturn($user->email);
        $mockSocialUser->shouldReceive('getName')->andReturn($user->name);
        $mockSocialUser->shouldReceive('getAvatar')->andReturn('avatar_placeholder');

        $mockSocialDriver->shouldReceive('user')->andReturn($mockSocialUser);
        $mockSocialite->shouldReceive('driver')->with('google')->andReturn($mockSocialDriver);
        $mockSocialDriver->shouldReceive('redirect')->andReturn(redirect('/'));

        $this->get('/login/service/google');
        $resp = $this->get('/login/service/google/callback');
        $resp->assertRedirect('/login');

        $this->assertFalse(auth()->check());
        $this->assertDatabaseMissing('users', ['email' => $user->email]);
    }
}
