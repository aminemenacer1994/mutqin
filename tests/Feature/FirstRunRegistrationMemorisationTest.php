<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FirstRunRegistrationMemorisationTest extends TestCase
{
    use RefreshDatabase;

    public function test_fresh_individual_registration_sets_first_session_flags_on_memorisation(): void
    {
        $email = 'first-run-'.uniqid('', true).'@example.com';

        $this->post(route('register'), [
            'intent' => 'first',
            'account_role' => 'individual',
            'name' => 'First Run Learner',
            'email' => $email,
            'password' => 'SecretPass12!',
            'password_confirmation' => 'SecretPass12!',
        ])->assertRedirect(route('memorisation'));

        $this->assertAuthenticated();
        $user = User::where('email', $email)->firstOrFail();
        $this->assertNotNull($user->email_verified_at);

        $page = $this->get(route('memorisation'));
        $page->assertOk();
        $page->assertSee('just_registered":true', false);
        $page->assertSee('window.mutqinJustRegisteredFlash = true', false);
        $page->assertSee('window.mutqinStartFirstSession = true', false);
    }
}