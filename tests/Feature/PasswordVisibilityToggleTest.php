<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PasswordVisibilityToggleTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_page_renders_password_visibility_toggles(): void
    {
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('data-password-toggle-button', false)
            ->assertSee('data-password-toggle-input', false)
            ->assertSee('password_confirmation', false);
    }

    public function test_login_page_renders_password_visibility_toggle(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('data-password-toggle-button', false)
            ->assertSee('data-password-toggle-input', false);
    }

    public function test_super_admin_login_page_renders_password_visibility_toggle(): void
    {
        $this->get('/super-admin/login')
            ->assertOk()
            ->assertSee('data-password-toggle-button', false)
            ->assertSee('data-password-toggle-input', false);
    }

    public function test_settings_page_renders_password_visibility_toggles_for_user_forms(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create(['role' => 0]);

        $this->actingAs($admin)
            ->get(route('settings.index'))
            ->assertOk()
            ->assertSee('normal_user_password', false)
            ->assertSee('edit_password', false)
            ->assertSee('data-password-toggle-button', false)
            ->assertSee('data-password-toggle-input', false);
    }
}
