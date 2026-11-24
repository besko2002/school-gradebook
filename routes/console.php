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

Artisan::command('admin:create {name} {email}', function (string $name, string $email) {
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

    $admin = User::create([
        'name' => $name,
        'email' => $email,
        'password_hash' => Hash::make($password),
        'role' => 'admin',
        'is_active' => true,
    ]);
    $this->info("Administrator account created for {$admin->email}.");
    return 0;
})->purpose('Provision a school administrator account interactively');
