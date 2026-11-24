<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Str;

class ProvisionAccount
{
    public function __construct(private readonly IssueActivationLink $issueActivationLink)
    {
    }

    /**
     * Provision an inactive school-managed account and return it together with
     * its one-time activation token.
     *
     * @return array{user: User, token: string}
     */
    public function execute(
        string $name,
        string $email,
        string $role,
        ?string $studentNumber = null,
    ): array {
        $user = User::create([
            'name' => $name,
            'email' => $email,
            // Unusable until the recipient sets a password through activation.
            'password_hash' => bcrypt(Str::random(64)),
            'role' => $role,
            'student_number' => $studentNumber,
            'is_active' => false,
        ]);

        $token = $this->issueActivationLink->execute($user);

        return ['user' => $user, 'token' => $token];
    }
}
