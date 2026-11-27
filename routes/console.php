<?php

use Illuminate\Support\Facades\Artisan;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

Artisan::command('teacher:create {name} {email}', function (string $name, string $email) {
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $this->error('Enter a valid email address.');
        return 1;
    }
    if (User::where('email', $email)->exists()) {
        $this->error('That email address is already in use.');
        return 1;
    }

    $password = $this->secret('Password (minimum 8 characters)');
    if (!$password || strlen($password) < 8) {
        $this->error('Password must be at least 8 characters.');
        return 1;
    }
    if ($password !== $this->secret('Confirm password')) {
        $this->error('The passwords did not match.');
        return 1;
    }

    $teacher = User::create([
        'name' => $name,
        'email' => $email,
        'password_hash' => Hash::make($password),
        'role' => 'teacher',
        'is_active' => true,
    ]);
    $this->info("Teacher account created for {$teacher->email}.");
    return 0;
})->purpose('Provision a teacher account interactively');

Artisan::command('admin:create {name} {email} {--from-env : Bootstrap using GRADEBOOK_ADMIN_PASSWORD}',
    function (string $name, string $email) {
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $this->error('Enter a valid email address.');
        return 1;
    }
    $fromEnv = $this->option('from-env');
    $existing = User::where('email', $email)->first();
    if ($existing) {
        if ($fromEnv && $existing->role === 'admin' && $existing->is_active) {
            return 0;
        }

        $this->error('That email address is already in use.');
        return 1;
    }

    $password = $fromEnv ? getenv('GRADEBOOK_ADMIN_PASSWORD') : $this->secret('Password (minimum 8 characters)');
    if ($fromEnv && (!is_string($password) || strlen($password) < 16 || strlen($password) > 72)) {
        $this->error('GRADEBOOK_ADMIN_PASSWORD must be 16 to 72 bytes for deployment bootstrap.');
        return 1;
    }
    if (!$fromEnv && (!$password || strlen($password) < 8)) {
        $this->error('Password must be at least 8 characters.');
        return 1;
    }
    if (!$fromEnv && $password !== $this->secret('Confirm password')) {
        $this->error('The passwords did not match.');
        return 1;
    }

    $attributes = [
        'name' => $name,
        'password_hash' => Hash::make($password),
        'role' => 'admin',
        'is_active' => true,
    ];
    if ($fromEnv) {
        $admin = User::firstOrCreate(['email' => $email], $attributes);
        if ($admin->role !== 'admin' || !$admin->is_active) {
            $this->error('That email address is already in use.');
            return 1;
        }
        $this->info('Administrator bootstrap complete.');
    } else {
        $admin = User::create(['email' => $email] + $attributes);
        $this->info("Administrator account created for {$admin->email}.");
    }
    return 0;
})->purpose('Provision a school administrator account');
