<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        if (! (bool) Setting::get('registration_enabled', true)) {
            throw ValidationException::withMessages([
                'registration' => [Setting::get('registration_disabled_message', 'Registration is currently disabled.')],
            ]);
        }

        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            'terms' => ['accepted'],
        ], [
            'terms.accepted' => 'You must accept the Terms and Conditions and the Privacy Policy to create an account.',
        ])->validate();

        $defaultWorkspaceId = Workspace::query()
            ->whereNull('archived_at')
            ->orderBy('id')
            ->value('id');

        $user = User::create([
            'first_name' => $input['first_name'],
            'middle_name' => $input['middle_name'] ?? null,
            'last_name' => $input['last_name'],
            'email' => $input['email'],
            'password' => $input['password'],
        ]);

        if ($defaultWorkspaceId) {
            $user->forceFill(['current_workspace_id' => (int) $defaultWorkspaceId])->save();
        }

        return $user;
    }
}
