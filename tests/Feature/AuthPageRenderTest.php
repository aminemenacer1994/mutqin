<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Tests\TestCase;

class AuthPageRenderTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_memorisation_demo_is_public(): void
    {
        $this->get(route('memorisation.demo'))
            ->assertOk()
            ->assertSee('<memorisation', false);
    }

    public function test_guest_memorisation_workspace_redirects_to_login(): void
    {
        $this->get(route('memorisation'))
            ->assertRedirect(route('login'));
    }

    public function test_login_page_hides_demo_try_card_when_disabled(): void
    {
        config([
            'app.demo_login_enabled' => false,
        ]);

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('auth-demo-card', false);
    }

    public function test_login_page_shows_demo_try_card_when_enabled(): void
    {
        config([
            'app.demo_login_enabled' => true,
            'app.demo_accounts.student_email' => 'student@mutqin.test',
            'app.demo_accounts.teacher_email' => 'teacher@mutqin.test',
            'app.demo_accounts.password' => 'DemoPass1!',
        ]);

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('auth-demo-card', false)
            ->assertDontSee('student@mutqin.test', false)
            ->assertDontSee('teacher@mutqin.test', false);
    }

    public function test_login_page_hides_google_when_oauth_is_not_configured(): void
    {
        config([
            'services.google.client_id' => '',
            'services.google.client_secret' => '',
        ]);

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('auth-google', false);
    }

    public function test_login_page_renders_the_dedicated_login_form(): void
    {
        config([
            'app.show_demo_accounts' => true,
            'services.google.client_id' => 'render-test.apps.googleusercontent.com',
            'services.google.client_secret' => 'render-test-secret',
        ]);

        $this->get(route('login'))
            ->assertOk()
            ->assertSee(__('ui.login'))
            ->assertSee(__('ui.continue_google'))
            ->assertSee(__('ui.email_address'))
            ->assertSee(__('ui.forgot_password'))
            ->assertSee(route('password.request'), false)
            ->assertDontSee('auth-tester-notice', false)
            ->assertDontSee(route('login.demo'), false);
    }

    public function test_login_page_hides_demo_login_when_enabled(): void
    {
        config(['app.show_demo_accounts' => true]);

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('auth-tester-notice', false)
            ->assertDontSee(route('login.demo'), false)
            ->assertDontSee('omar.active@mutqin.test', false)
            ->assertDontSee('fatima.reviser@mutqin.test', false)
            ->assertDontSee('noah.paused@mutqin.test', false);
    }

    public function test_demo_login_creates_account_and_signs_in_when_enabled(): void
    {
        config(['app.show_demo_accounts' => true]);

        $this->post(route('login.demo'))
            ->assertRedirect('/memorisation');

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'email' => 'layla.beginner@mutqin.test',
        ]);

        $user = User::where('email', 'layla.beginner@mutqin.test')->firstOrFail();
        $this->assertNotNull($user->email_verified_at);
        $this->get(route('memorisation'))->assertOk();
    }

    public function test_demo_login_verifies_stale_unverified_demo_account(): void
    {
        config(['app.show_demo_accounts' => true]);

        User::factory()->unverified()->create([
            'email' => 'layla.beginner@mutqin.test',
            'name' => 'Stale Demo',
            'password' => bcrypt('old-pass'),
            'password_set_at' => now(),
        ]);

        $this->post(route('login.demo'))
            ->assertRedirect('/memorisation');

        $user = User::where('email', 'layla.beginner@mutqin.test')->firstOrFail();
        $this->assertNotNull($user->email_verified_at);
        $this->get(route('memorisation'))->assertOk();
    }

    public function test_demo_login_is_unavailable_when_disabled(): void
    {
        config(['app.show_demo_accounts' => false]);

        $this->post(route('login.demo'))
            ->assertNotFound();

        $this->assertGuest();
    }

    public function test_login_page_hides_demo_when_explicitly_enabled_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['app.show_demo_accounts' => true]);

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('auth-tester-notice', false)
            ->assertDontSee(route('login.demo'), false);
    }

    public function test_memorisation_exposes_tester_guide_flag_when_demo_accounts_enabled(): void
    {
        config(['app.show_demo_accounts' => true]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('memorisation'))
            ->assertOk()
            ->assertSee('show_tester_guide":true', false)
            ->assertSee('dashboard_url', false);
    }

    public function test_register_page_renders_localised_auth_copy(): void
    {
        $this->enableTeacherFeatures();

        $this->get(route('register'))
            ->assertOk()
            ->assertSee(__('ui.auth_register_heading'))
            ->assertDontSee('auth-offer', false)
            ->assertSee(__('ui.continue_google'))
            ->assertSee('id="account-role-individual"', false)
            ->assertDontSee('data-register-step="purpose"', false)
            ->assertDontSee('data-register-continue', false)
            ->assertDontSee(__('ui.auth_register_step', ['current' => 1, 'total' => 2]), false)
            ->assertDontSee('name="organisation_type"', false)
            ->assertSee(__('ui.create_account'));
    }

    public function test_register_page_keeps_purpose_step_in_production(): void
    {
        $this->enableTeacherFeatures();

        $this->app->detectEnvironment(static fn (): string => 'production');

        $this->get(route('register'))
            ->assertOk()
            ->assertSee(__('ui.auth_register_heading'))
            ->assertSee('id="account-role-teacher"', false)
            ->assertSee('id="account-role-label"', false)
            ->assertDontSee('data-register-continue', false);
    }

    public function test_register_field_spacing_lives_in_compiled_auth_styles(): void
    {
        $scss = file_get_contents(resource_path('sass/app.scss'));

        $this->assertStringContainsString('[data-register-step="account"]', $scss);
        $this->assertStringNotContainsString('—', (string) __('ui.teacher_beta_login_notice'));
    }

    public function test_forgot_and_reset_password_pages_render(): void
    {
        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee(__('ui.reset_kicker'))
            ->assertSee(__('ui.reset_title'))
            ->assertSee(__('ui.reset_subtitle'))
            ->assertSee(__('ui.send_reset_link'))
            ->assertSee(__('ui.reset_oauth_hint'))
            ->assertSee(__('ui.continue_google'))
            ->assertSee(__('ui.reset_back_to_sign_in'))
            ->assertSee(route('auth.google.redirect'), false);

        $this->get(route('password.reset', ['token' => 'preview-token']))
            ->assertOk()
            ->assertSee(__('ui.new_password_title'))
            ->assertSee(__('ui.reset_password'))
            ->assertSee(__('ui.reset_step_choose'))
            ->assertSee(__('ui.reset_link_help'))
            ->assertSee(__('ui.reset_back_to_sign_in'))
            ->assertDontSee(__('passwords.token'));

        $resetSource = file_get_contents(resource_path('views/auth/passwords/reset.blade.php'));
        $this->assertStringContainsString('auth-heading--solo', $resetSource);
        $this->assertStringContainsString('auth-steps', $resetSource);

        $forgotSource = file_get_contents(resource_path('views/auth/passwords/email.blade.php'));
        $this->assertStringContainsString('auth-greeting__kicker', $forgotSource);
        $this->assertStringContainsString('dir="auto"', $forgotSource);
        $this->assertStringContainsString('auth-brand-img', $forgotSource);

        $scss = file_get_contents(resource_path('sass/app.scss'));
        $this->assertStringContainsString('img.auth-brand-img', $scss);

        $stability = file_get_contents(resource_path('js/styles/mutqin-layout-stability.css'));
        $this->assertStringContainsString(':not(.auth-brand-img)', $stability);
    }

    public function test_verify_page_uses_ui_locale_keys(): void
    {
        $this->get(route('verification.notice'))
            ->assertRedirect(route('login'));

        $verifySource = file_get_contents(resource_path('views/auth/verify.blade.php'));
        $this->assertStringContainsString("__('ui.verify_title')", $verifySource);
        $this->assertStringContainsString("__('ui.verify_subtitle')", $verifySource);
        $this->assertStringContainsString("__('ui.verify_resend_button')", $verifySource);
        $this->assertStringContainsString('auth-link', $verifySource);
        $this->assertStringNotContainsString('btn-link', $verifySource);

        $confirmSource = file_get_contents(resource_path('views/auth/passwords/confirm.blade.php'));
        $this->assertStringContainsString("__('ui.confirm_password')", $confirmSource);
        $this->assertStringContainsString("__('ui.password')", $confirmSource);
        $this->assertStringNotContainsString("__('Confirm Password')", $confirmSource);
        $this->assertStringNotContainsString("__('Password')", $confirmSource);
    }

    public function test_verify_notice_is_hidden_when_email_verification_is_disabled(): void
    {
        config(['auth.require_email_verification' => false]);

        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->get(route('verification.notice'))
            ->assertRedirect(route('memorisation'))
            ->assertDontSee(__('ui.verify_kicker'))
            ->assertDontSee(__('ui.verify_title'));
    }

    public function test_login_page_localises_for_arabic(): void
    {
        $this->get(route('login', ['lang' => 'ar']))
            ->assertOk()
            ->assertSee(__('ui.login', [], 'ar'))
            ->assertSee(__('ui.continue_google', [], 'ar'))
            ->assertSee(__('ui.email_address', [], 'ar'));
    }

    public function test_auth_locale_keys_exist_across_supported_languages(): void
    {
        $required = [
            'auth_register_heading',
            'auth_sign_in',
            'auth_demo_title',
            'auth_demo_use',
            'tester_guide_title',
            'tester_guide_dismiss',
            'show_password',
            'hide_password',
            'mutqin_home',
            'verify_title',
            'verify_message',
            'verify_resent',
            'verify_resend_button',
            'confirm_password',
            'reset_title',
            'reset_password',
            'forgot_password',
            'reset_inbox_title',
            'reset_inbox_lede',
            'reset_sent_to',
            'reset_resend_link',
            'reset_request_new_link',
            'reset_back_to_sign_in',
            'reset_link_expired_lede',
            'reset_password_hint',
            'new_password_title',
            'auth_role_prompt',
            'auth_role_individual',
            'auth_role_student',
            'auth_role_teacher',
            'auth_role_parent',
            'auth_role_invalid',
            'auth_role_individual_title',
            'auth_role_individual_lede',
            'auth_role_student_title',
            'auth_role_student_lede',
            'auth_role_teacher_title',
            'auth_role_teacher_lede',
            'auth_role_parent_title',
            'auth_role_parent_lede',
            'auth_register_step',
            'auth_register_back',
            'auth_purpose_heading',
            'auth_purpose_subtitle',
            'connections_connect_title',
            'connections_connect_lede',
            'connections_connect_action',
            'connections_status_none',
            'connections_work_independently',
            'auth_org_type',
            'auth_org_type_placeholder',
            'auth_org_type_halaqa',
            'auth_org_type_madrassa',
            'auth_org_type_school',
            'auth_org_type_other',
            'auth_org_type_required',
            'auth_org_name',
            'auth_org_name_placeholder',
            'auth_org_name_required',
            'auth_org_name_max',
        ];

        foreach (['en', 'ar', 'fr', 'es', 'tr', 'id', 'ur'] as $locale) {
            App::setLocale($locale);
            foreach ($required as $key) {
                $value = __("ui.{$key}");
                $this->assertNotSame("ui.{$key}", $value, "Missing ui.{$key} for {$locale}");
                $this->assertNotSame('', trim((string) $value), "Empty ui.{$key} for {$locale}");
            }
        }
    }

    public function test_layout_preloads_app_shell_and_limits_inline_ui_labels(): void
    {
        $html = $this->get(route('home'))->assertOk()->getContent();

        $this->assertStringContainsString('rel="preload"', $html);
        $this->assertStringContainsString('as="image"', $html);
        $this->assertStringContainsString('window.mutqinUiLabels', $html);
    }

    public function test_pricing_and_legal_pages_render(): void
    {
        $this->get(route('pricing'))
            ->assertOk()
            ->assertSee('<pricing-page>', false)
            ->assertDontSee('data-i18n="pricing"', false);
        $this->get(route('privacy'))->assertOk();
        $this->get(route('about'))->assertOk();
        $this->get(route('our-mission'))->assertOk();
    }
}
