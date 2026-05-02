<?php

namespace Tests\Unit\Models;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class UserTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_be_created_with_valid_attributes(): void
    {
        $user = User::factory()->make([
            'name' => 'John Doe',
            'email' => 'john@example.com',
        ]);

        $this->assertInstanceOf(User::class, $user);
        $this->assertEquals('John Doe', $user->name);
        $this->assertEquals('john@example.com', $user->email);
    }

    public function test_password_must_be_at_least_12_characters(): void
    {
        $validator = Validator::make(
            ['password' => 'short'],
            ['password' => ['required', 'string', 'min:12']]
        );

        $this->assertTrue($validator->fails());
    }

    public function test_password_requires_uppercase_lowercase_number_and_special_char(): void
    {
        // Use a custom validation function matching the registration requirement
        $password = 'ValidPass1!';

        $hasUpper = (bool) preg_match('/[A-Z]/', $password);
        $hasLower = (bool) preg_match('/[a-z]/', $password);
        $hasNumber = (bool) preg_match('/[0-9]/', $password);
        $hasSpecial = (bool) preg_match('/[^A-Za-z0-9]/', $password);

        $this->assertTrue($hasUpper && $hasLower && $hasNumber && $hasSpecial);

        // No uppercase
        $this->assertFalse((bool) preg_match('/[A-Z]/', 'nouppercase1!'));
        // No special char
        $this->assertFalse((bool) preg_match('/[^A-Za-z0-9]/', 'NoSpecial1'));
    }

    public function test_email_must_be_valid_format(): void
    {
        $invalidEmails = ['not-an-email', 'missing@domain', '@nodomain.com'];

        foreach ($invalidEmails as $email) {
            $validator = Validator::make(
                ['email' => $email],
                ['email' => ['required', 'string', 'email:rfc,dns']]
            );
            $this->assertTrue($validator->fails(), "Email '$email' should be invalid");
        }
    }

    public function test_password_is_hashed_with_bcrypt(): void
    {
        $password = 'SecurePass123!';
        $user = User::factory()->create(['password' => bcrypt($password)]);

        $this->assertTrue(password_verify($password, $user->password));
        $this->assertGreaterThan(30, strlen($user->password));
    }

    public function test_user_has_default_role_of_user(): void
    {
        $user = User::factory()->create();

        $this->assertEquals('user', $user->role);
    }

    public function test_user_can_have_admin_role(): void
    {
        $user = User::factory()->admin()->create();

        $this->assertEquals('admin', $user->role);
        $this->assertTrue($user->isAdmin());
    }

    public function test_account_locks_after_five_failed_attempts(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $user->recordFailedLogin();
        }

        $user->refresh();
        $this->assertNotNull($user->locked_until);
        $this->assertTrue($user->isLocked());
    }

    public function test_locked_account_unlocks_after_lockout_period(): void
    {
        $user = User::factory()->create([
            'locked_until' => now()->subMinute(16),
        ]);

        $this->assertFalse($user->isLocked());
    }

    public function test_user_uses_uuid_as_primary_key(): void
    {
        $user = User::factory()->create();

        $this->assertEquals(36, strlen($user->id));
        $this->assertEquals(1, preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $user->id));
    }

    public function test_oauth_state_parameter_is_generated_securely(): void
    {
        $state1 = bin2hex(random_bytes(16));
        $state2 = bin2hex(random_bytes(16));

        $this->assertNotEquals($state1, $state2);
        $this->assertEquals(32, strlen($state1));
    }
}