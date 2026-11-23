<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Create the platform admin (console only, Phase 08).
 *
 * Usage: php artisan platform:admin:create {email} {--name=}
 *
 * - No --password option: the password is always read via hidden prompts
 *   (password + confirmation) and never printed, logged or seeded.
 * - Non-interactive runs are refused.
 * - An already-registered email (ANY role) is refused and never
 *   updated or promoted.
 */
class CreatePlatformAdmin extends Command
{
    protected $signature = 'platform:admin:create
        {email : Platform yöneticisinin e-posta adresi}
        {--name= : Platform yöneticisinin görünen adı}';

    protected $description = 'Create a platform admin (console only, no public registration)';

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Bu komut yalnızca etkileşimli kipte çalışır.');

            return self::FAILURE;
        }

        $rawEmail = (string) $this->argument('email');
        $email = mb_strtolower(trim($rawEmail));

        $emailValidator = Validator::make(['email' => $email], [
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
        ], [
            'email.required' => 'E-posta zorunludur.',
            'email.email' => 'Geçerli bir e-posta adresi girin.',
        ]);

        if ($emailValidator->fails()) {
            $this->error((string) $emailValidator->errors()->first('email'));

            return self::FAILURE;
        }

        $rawName = $this->option('name');
        $name = is_string($rawName) && trim($rawName) !== ''
            ? trim($rawName)
            : trim((string) $this->ask('Ad Soyad'));

        $nameValidator = Validator::make(['name' => $name], [
            'name' => ['required', 'string', 'max:255'],
        ], [
            'name.required' => 'Ad soyad zorunludur.',
        ]);

        if ($nameValidator->fails()) {
            $this->error((string) $nameValidator->errors()->first('name'));

            return self::FAILURE;
        }

        $password = $this->secret('Şifre (en az 12 karakter)', false);
        $confirmation = $this->secret('Şifre (tekrar)', false);

        if (! is_string($password) || $password === '' || $password !== $confirmation) {
            $this->error('Şifreler eşleşmiyor.');

            return self::FAILURE;
        }

        $passwordValidator = Validator::make(['password' => $password], [
            'password' => ['required', 'string', Password::min(12)],
        ], [
            'password.required' => 'Şifre zorunludur.',
        ]);

        if ($passwordValidator->fails()) {
            $this->error((string) $passwordValidator->errors()->first('password'));

            return self::FAILURE;
        }

        $exists = User::query()->whereRaw('lower(email) = ?', [$email])->exists();

        if ($exists) {
            $this->error('Bu e-posta zaten kayıtlı.');

            return self::FAILURE;
        }

        try {
            $user = new User;
            $user->setAttribute('name', $name);
            $user->setAttribute('email', $email);
            $user->setAttribute('password', Hash::make($password));
            $user->setAttribute('tenant_id', null);
            $user->setAttribute('role', User::ROLE_PLATFORM_ADMIN);
            $user->setAttribute('email_verified_at', now());
            $user->save();
        } catch (QueryException) {
            $this->error('Yönetici oluşturulamadı.');

            return self::FAILURE;
        }

        $this->info('Platform yöneticisi oluşturuldu: '.$email);

        return self::SUCCESS;
    }
}
