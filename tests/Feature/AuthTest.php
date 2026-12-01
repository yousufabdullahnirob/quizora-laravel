<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_student_can_register_and_lands_on_their_dashboard(): void
    {
        $this->post('/register', $this->signUp())->assertRedirect(route('student.dashboard'));

        $this->assertDatabaseHas('users', ['email' => 'new@example.com', 'role' => 'student']);
    }

    public function test_anyone_can_sign_up_as_a_teacher(): void
    {
        $this->post('/register', $this->signUp(['role' => 'teacher', 'roll_no' => '12']))->assertRedirect(route('teacher.dashboard'));

        $this->assertDatabaseHas('users', ['email' => 'new@example.com', 'role' => 'teacher', 'roll_no' => null]);
    }

    public function test_nobody_can_register_as_an_admin(): void
    {
        $this->post('/register', $this->signUp(['role' => 'admin']))->assertSessionHasErrors('role');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_login_checks_the_password_and_blocked_accounts(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('student.dashboard'));
        $this->post('/logout');

        $blocked = User::factory()->blocked()->create();
        $this->post('/login', ['email' => $blocked->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_a_user_blocked_while_signed_in_is_logged_out(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/student/dashboard')->assertOk();

        $user->update(['is_blocked' => true]);

        $this->get('/student/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_each_role_is_kept_in_its_own_area(): void
    {
        $this->get('/admin/dashboard')->assertRedirect('/login');
        foreach ([User::factory()->create(), User::factory()->teacher()->create()] as $user) {
            $this->actingAs($user)->get('/admin/dashboard')->assertRedirect($user->homeUrl());
            $this->actingAs($user)->get('/admin/users')->assertRedirect($user->homeUrl());
        }
    }

    public function test_password_reset_with_the_emailed_code(): void
    {
        $user = User::factory()->create(['reset_otp' => bcrypt('123456'), 'reset_expires' => now()->addMinutes(5)]);
        $form = ['email' => $user->email, 'password' => 'brandnew1', 'confirm' => 'brandnew1'];

        $this->post('/reset', [...$form, 'otp' => '000000'])->assertSessionHasErrors('otp');
        $this->post('/reset', [...$form, 'otp' => '123456'])->assertRedirect(route('login'));
        $this->post('/login', ['email' => $user->email, 'password' => 'brandnew1'])->assertRedirect(route('student.dashboard'));
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function signUp(array $overrides = []): array
    {
        return [...['role' => 'student', 'name' => 'New Person', 'email' => 'new@example.com', 'password' => 'secret123', 'confirm' => 'secret123'], ...$overrides];
    }
}
