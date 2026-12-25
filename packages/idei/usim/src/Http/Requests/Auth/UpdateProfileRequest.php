<?php

declare(strict_types=1);

namespace Idei\Usim\Http\Requests\Auth;

use Closure;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\DTOs\UpdateProfileData;
use Idei\Usim\Http\Requests\UIRequest;
use Idei\Usim\Screens\Auth\Profile;
use Idei\Usim\Services\Auth\UsernameNormalizer;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class UpdateProfileRequest extends UIRequest
{
    public protected(set) string $name = '';

    public protected(set) ?string $username = null;

    protected bool $toastFirstError = true;

    /**
     * @var array<string, string>
     */
    protected array $map = [
        'name' => 'input_name',
        'username' => 'input_username',
    ];

    protected function prepareForValidation(): void
    {
        $rawName = $this->input('name');
        $rawUsername = $this->input('username');

        $this->merge([
            'name' => is_string($rawName) ? trim($rawName) : '',
            'username' => is_string($rawUsername) ? $rawUsername : null,
        ]);
    }

    public function hasUsernameInput(): bool
    {
        return array_key_exists('input_username', $this->rawParameters)
            || array_key_exists('username', $this->rawParameters);
    }

    /**
     * @return array<string, string|list<string|Closure>>
     */
    public function rules(): array
    {
        $user = Auth::user();
        $userRepository = app(UserRepositoryInterface::class);
        $usernameConfig = UsimConfig::identity()->username;

        $rules = [
            'name' => [
                'required',
                'string',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail) use ($user): void {
                    if (! $user instanceof Model) {
                        $fail(t('screens.auth.profile.toast.unauthenticated'));
                    }
                },
            ],
        ];

        if ($user instanceof Model
            && $usernameConfig->enabled
            && Schema::hasColumn($user->getTable(), 'username')
            && $this->hasUsernameInput()
        ) {
            $isRoot = method_exists($user, 'isRoot') && (bool) $user->isRoot();

            $rules['username'] = [
                'nullable',
                'string',
                function (string $attribute, mixed $value, Closure $fail) use ($user, $usernameConfig, $userRepository, $isRoot): void {
                    $rawUsername = is_string($value) ? $value : null;
                    $usernameError = UsernameNormalizer::validate($rawUsername, $usernameConfig, allowReserved: $isRoot);
                    if ($usernameError !== null) {
                        $fail($usernameError);

                        return;
                    }

                    $normalized = UsernameNormalizer::normalize($rawUsername);
                    $rawCurrent = method_exists($user, 'getUsername') ? $user->getUsername() : $user->getAttribute('username');
                    $currentNormalized = UsernameNormalizer::normalize(is_string($rawCurrent) ? $rawCurrent : null);

                    if ($normalized === null || $normalized === $currentNormalized) {
                        return;
                    }

                    if ($this->screen instanceof Profile) {
                        $usernameInput = $this->screen->getUsernameInput();
                        if ($usernameInput !== null
                            && $usernameInput->isUsernameVerifyEnabled()
                            && ! $this->screen->isUsernameInputVerified($usernameInput, $normalized)
                        ) {
                            $fail(t('usim.component.input.username_verification.errors.not_verified'));

                            return;
                        }
                    }

                    $key = $user->getKey();
                    $ignoreId = is_int($key) || is_string($key) ? $key : null;
                    if ($userRepository->usernameExists($normalized, ignoreId: $ignoreId)) {
                        $translated = t('screens.auth.profile.validation.username_taken');
                        $fail($translated !== '' && $translated !== 'screens.auth.profile.validation.username_taken'
                            ? $translated
                            : 'This username is already taken.');
                    }
                },
            ];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => t('screens.auth.profile.validation.name_required'),
        ];
    }

    public function toProfileData(?string $profileImage): UpdateProfileData
    {
        return new UpdateProfileData(
            name: $this->name,
            username: $this->username,
            hasUsername: $this->hasUsernameInput(),
            profileImage: $profileImage,
        );
    }
}
