<?php

use App\Models\User;
use Idei\Usim\Contracts\AuthSessionServiceInterface;
use Idei\Usim\Contracts\EmailVerificationCodeServiceInterface;
use Idei\Usim\Contracts\LoginActionInterface;
use Idei\Usim\Contracts\PasswordResetActionInterface;
use Idei\Usim\Contracts\RegisterActionInterface;
use Idei\Usim\Contracts\UsernameAvailabilityServiceInterface;
use Idei\Usim\DTOs\AuthResult;
use Idei\Usim\DTOs\LoginCredentials;
use Idei\Usim\DTOs\PasswordResetResult;
use Idei\Usim\DTOs\RegisterData;
use Idei\Usim\DTOs\RegistrationResult;
use Idei\Usim\Enums\AuthStatus;
use Idei\Usim\Events\UsimEvent;
use Idei\Usim\Http\Requests\Auth\ForgotPasswordRequest;
use Idei\Usim\Http\Requests\Auth\LoginRequest;
use Idei\Usim\Http\Requests\Auth\RegisterRequest;
use Idei\Usim\Http\Requests\Auth\ResetPasswordRequest;
use Idei\Usim\Screen;
use Idei\Usim\Screens\Auth\ForgotPassword;
use Idei\Usim\Screens\Auth\Login;
use Idei\Usim\Screens\Auth\Register;
use Idei\Usim\Screens\Auth\ResetPassword;

it('allows Login screen to be tested in memory with mocked LoginActionInterface on success', function () {
    $loginActionMock = Mockery::mock(LoginActionInterface::class);
    $loginActionMock->shouldReceive('execute')
        ->once()
        ->withArgs(function (LoginCredentials $credentials, bool $startSession) {
            return $credentials->email === 'admin@test.com'
                && $credentials->password === 'secret123'
                && $startSession === true;
        })
        ->andReturnUsing(function () {
            event(new UsimEvent('logged_user', [
                'token' => 'mock-auth-token-123',
                'message' => 'Inicio de sesión exitoso',
            ]));

            return AuthResult::success(
                redirectTo: '/dashboard',
                token: 'mock-auth-token-123',
                message: 'Inicio de sesión exitoso'
            );
        });

    app()->instance(LoginActionInterface::class, $loginActionMock);

    /** @var Login $screen */
    $screen = Screen::make(Login::class);
    $screen->render();

    $request = (new LoginRequest)->initialize($screen, [
        'login_email' => 'admin@test.com',
        'login_password' => 'secret123',
        'remember' => false,
    ]);
    $request->validate();

    $screen->onSubmitLogin($request);

    $changes = $screen->getUiChanges()->all();

    // Verify UI feedback toast
    expect($changes)->toHaveKey('toast');
    expect($changes['toast']['type'])->toBe('success');
    expect($changes['toast']['message'])->toBe('Inicio de sesión exitoso');
});

it('allows Login screen to handle failure in memory with mocked LoginActionInterface', function () {
    $loginActionMock = Mockery::mock(LoginActionInterface::class);
    $loginActionMock->shouldReceive('execute')
        ->once()
        ->andReturnUsing(function () {
            event(new UsimEvent('login_failed', [
                'message' => 'Credenciales inválidas',
            ]));

            return AuthResult::failed(
                status: AuthStatus::BAD_CREDENTIALS,
                message: 'Credenciales inválidas'
            );
        });

    app()->instance(LoginActionInterface::class, $loginActionMock);

    /** @var Login $screen */
    $screen = Screen::make(Login::class);
    $screen->render();

    $request = (new LoginRequest)->initialize($screen, [
        'login_email' => 'wrong@test.com',
        'login_password' => 'badpassword',
        'remember' => false,
    ]);
    $request->validate();

    $screen->onSubmitLogin($request);

    $changes = $screen->getUiChanges()->all();

    expect($changes)->toHaveKey('toast');
    expect($changes['toast']['type'])->toBe('error');
    expect($changes['toast']['message'])->toBe('Credenciales inválidas');
});

it('allows Register screen to be tested in memory with mocked RegisterActionInterface on success', function () {
    $mockUser = Mockery::mock(User::class);

    $registerActionMock = Mockery::mock(RegisterActionInterface::class);
    $registerActionMock->shouldReceive('execute')
        ->once()
        ->withArgs(function (RegisterData $data) {
            return $data->name === 'Juan Pérez'
                && $data->email === 'juan@test.com'
                && $data->password === 'password123';
        })
        ->andReturn(RegistrationResult::success(
            message: 'Registro exitoso',
            user: $mockUser,
            token: 'mock-reg-token-456'
        ));

    $authSessionMock = Mockery::mock(AuthSessionServiceInterface::class);
    $authSessionMock->shouldReceive('establishSession')
        ->once()
        ->with($mockUser, 'main', 'mock-reg-token-456');

    $emailOtpMock = Mockery::mock(EmailVerificationCodeServiceInterface::class);
    $emailOtpMock->shouldReceive('normalizeEmail')->andReturnUsing(fn (string $e): string => mb_strtolower(trim($e)));
    $emailOtpMock->shouldReceive('isVerified')->andReturn(true);
    $emailOtpMock->shouldReceive('consumeVerification')->andReturn(true);

    $usernameAvailMock = Mockery::mock(UsernameAvailabilityServiceInterface::class);
    $usernameAvailMock->shouldReceive('isReservedByOwner')->andReturn(true);
    $usernameAvailMock->shouldReceive('consume')->andReturn(true);

    app()->instance(RegisterActionInterface::class, $registerActionMock);
    app()->instance(AuthSessionServiceInterface::class, $authSessionMock);
    app()->instance(EmailVerificationCodeServiceInterface::class, $emailOtpMock);
    app()->instance(UsernameAvailabilityServiceInterface::class, $usernameAvailMock);

    /** @var Register $screen */
    $screen = Screen::make(Register::class);
    $screen->render();

    $screen->getEmailInput()?->markEmailVerified('juan@test.com');
    $screen->getUsernameInput()?->markUsernameVerified('juan_perez');

    $request = (new RegisterRequest)->initialize($screen, [
        'name' => 'Juan Pérez',
        'username' => 'juan_perez',
        'email' => 'juan@test.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'accept_terms' => true,
    ]);
    $request->validate();

    $screen->onSubmitRegister($request);

    $changes = $screen->getUiChanges()->all();

    expect($changes)->toHaveKey('toast');
    expect($changes['toast']['type'])->toBe('success');
    expect($changes['toast']['message'])->toBe('Registro exitoso');
});

it('allows Register screen to handle validation errors in memory', function () {
    $registerActionMock = Mockery::mock(RegisterActionInterface::class);
    $registerActionMock->shouldReceive('execute')
        ->once()
        ->andReturn(RegistrationResult::failed(
            message: 'El correo ya existe',
            errors: ['email' => ['El correo ya existe en el sistema']]
        ));

    $emailOtpMock = Mockery::mock(EmailVerificationCodeServiceInterface::class);
    $emailOtpMock->shouldReceive('normalizeEmail')->andReturnUsing(fn (string $e): string => mb_strtolower(trim($e)));
    $emailOtpMock->shouldReceive('isVerified')->andReturn(true);

    $usernameAvailMock = Mockery::mock(UsernameAvailabilityServiceInterface::class);
    $usernameAvailMock->shouldReceive('isReservedByOwner')->andReturn(true);

    app()->instance(RegisterActionInterface::class, $registerActionMock);
    app()->instance(EmailVerificationCodeServiceInterface::class, $emailOtpMock);
    app()->instance(UsernameAvailabilityServiceInterface::class, $usernameAvailMock);

    /** @var Register $screen */
    $screen = Screen::make(Register::class);
    $screen->render();

    $screen->getEmailInput()?->markEmailVerified('duplicado@test.com');
    $screen->getUsernameInput()?->markUsernameVerified('juan_duplicado');

    $request = (new RegisterRequest)->initialize($screen, [
        'name' => 'Juan Duplicado',
        'username' => 'juan_duplicado',
        'email' => 'duplicado@test.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'accept_terms' => true,
    ]);
    $request->validate();

    $screen->onSubmitRegister($request);

    $changes = $screen->getUiChanges()->all();

    expect($changes)->toHaveKey('toast');
    expect($changes['toast']['type'])->toBe('error');
    expect($changes['toast']['message'])->toBe('El correo ya existe en el sistema');
});

it('allows ForgotPassword screen to be tested in memory with mocked PasswordResetActionInterface', function () {
    $actionMock = Mockery::mock(PasswordResetActionInterface::class);
    $actionMock->shouldReceive('sendResetLink')
        ->once()
        ->with('user@example.com')
        ->andReturn(PasswordResetResult::success('Enlace de recuperación enviado'));

    app()->instance(PasswordResetActionInterface::class, $actionMock);

    /** @var ForgotPassword $screen */
    $screen = Screen::make(ForgotPassword::class);
    $screen->render();

    $request = (new ForgotPasswordRequest)->initialize($screen, [
        'email' => 'user@example.com',
    ]);
    $request->validate();

    $screen->onSendLink($request);

    $changes = $screen->getUiChanges()->all();

    expect($changes)->toHaveKey('toast');
    expect($changes['toast']['type'])->toBe('success');
});

it('allows ResetPassword screen to be tested in memory with mocked PasswordResetActionInterface', function () {
    $actionMock = Mockery::mock(PasswordResetActionInterface::class);
    $actionMock->shouldReceive('resetPassword')
        ->once()
        ->with('valid-token', 'user@example.com', 'newPassword123', 'newPassword123')
        ->andReturn(PasswordResetResult::success('Contraseña restablecida exitosamente'));

    app()->instance(PasswordResetActionInterface::class, $actionMock);

    /** @var ResetPassword $screen */
    $screen = Screen::make(ResetPassword::class);
    $screen->render();

    $request = (new ResetPasswordRequest)->initialize($screen, [
        'token' => 'valid-token',
        'email' => 'user@example.com',
        'password' => 'newPassword123',
        'password_confirmation' => 'newPassword123',
    ]);
    $request->validate();

    $screen->onResetPassword($request);

    $changes = $screen->getUiChanges()->all();

    expect($changes)->toHaveKey('toast');
    expect($changes['toast']['type'])->toBe('success');
    expect($changes)->toHaveKey('redirect');
    expect($changes['redirect'])->toBe('/auth/login');
});

it('renders Register declaratively with verifiable email input and invitation toggle', function () {
    /** @var Register $screen */
    $screen = Screen::make(Register::class);
    $screen->render();
    $payload = $screen->getUiChanges()->all();

    $emailInput = findComponentByName($payload, 'email');
    $submitButton = findComponentByName($payload, 'btn_submit_register');
    $invitationToggle = findComponentByName($payload, 'btn_toggle_invitation');

    expect($emailInput)->not->toBeNull()
        ->and($emailInput['verify'] ?? false)->toBeTrue()
        ->and($submitButton)->not->toBeNull()
        ->and($submitButton['requires_verification'] ?? false)->toBeTrue()
        ->and($invitationToggle)->not->toBeNull();
});
