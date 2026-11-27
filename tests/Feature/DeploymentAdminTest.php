<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DeploymentAdminTest extends TestCase
{
    public function test_admin_bootstrap_requires_a_private_password_and_keeps_existing_credentials(): void
    {
        $email = 'deploy-admin@example.test';
        $arguments = ['name' => 'Portfolio Admin', 'email' => $email, '--from-env' => true];

        try {
            putenv('GRADEBOOK_ADMIN_PASSWORD=too-short');
            $this->artisan('admin:create', $arguments)->assertExitCode(1);
            $this->assertDatabaseMissing('users', ['email' => $email]);

            putenv('GRADEBOOK_ADMIN_PASSWORD=synthetic-bootstrap-fixture');
            $this->artisan('admin:create', $arguments)->assertSuccessful();
            $admin = User::where('email', $email)->sole();
            $this->assertSame('admin', $admin->role);
            $this->assertTrue($admin->is_active);
            $this->assertTrue(Hash::check('synthetic-bootstrap-fixture', $admin->password_hash));

            putenv('GRADEBOOK_ADMIN_PASSWORD=another-synthetic-fixture');
            $this->artisan('admin:create', $arguments)->assertSuccessful();
            $this->assertSame($admin->password_hash, $admin->fresh()->password_hash);
        } finally {
            putenv('GRADEBOOK_ADMIN_PASSWORD');
        }
    }

    public function test_admin_bootstrap_does_not_promote_an_existing_student(): void
    {
        $student = User::factory()->student()->create();

        try {
            putenv('GRADEBOOK_ADMIN_PASSWORD=synthetic-bootstrap-fixture');
            $this->artisan('admin:create', [
                'name' => 'Portfolio Admin', 'email' => $student->email, '--from-env' => true,
            ])->assertExitCode(1);
            $this->assertSame('student', $student->fresh()->role);
        } finally {
            putenv('GRADEBOOK_ADMIN_PASSWORD');
        }
    }
}
