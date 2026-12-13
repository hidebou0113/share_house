<?php

namespace App\Providers;

use App\Models\User;
use App\Support\JapanClock;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        // The master account has every administrator power; only it passes the master gate.
        Gate::define('admin', fn (User $user): bool => $user->isAdmin());
        Gate::define('master', fn (User $user): bool => $user->isMaster());
        // Check residency here too, so the gate stays safe even when used outside the resident middleware group.
        Gate::define('resident', fn (User $user): bool => $user->isResidentOn(app(JapanClock::class)->today()));

        RateLimiter::for('login', function (Request $request): Limit {
            $email = Str::lower(trim((string) $request->input('email')));

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
        });

        // Forgotten-password requests send email, so they are limited per address and network address, and per
        // network address. The address alone is not a key, so nobody can use up the limit of someone else's address.
        RateLimiter::for('password-reset', function (Request $request): array {
            $email = Str::lower(trim((string) $request->input('email')));

            return [
                Limit::perMinute(3)->by('email|'.$email.'|'.$request->ip()),
                Limit::perHour(20)->by('ip|'.$request->ip()),
            ];
        });

        // One rule for every new password: account creation and password reset.
        Password::defaults(fn (): Password => Password::min(12)->max(255)->letters()->numbers());

        $this->configurePasswordResetMail();
    }

    /**
     * Send the reset link to the account's own kind of reset page on APP_URL, with a Japanese message.
     */
    private function configurePasswordResetMail(): void
    {
        ResetPassword::createUrlUsing(function (User $user, string $token): string {
            $page = $user->isAdmin() ? '/admin/reset-password' : '/resident/reset-password';
            $query = http_build_query(
                ['token' => $token, 'email' => $user->getEmailForPasswordReset()],
                '',
                '&',
                PHP_QUERY_RFC3986,
            );

            // Built from APP_URL, never from the request: url() would use the request's Host header, so a forged
            // header could send a genuine reset email whose link hands the token to another site.
            return rtrim((string) config('app.url'), '/').$page.'?'.$query;
        });

        ResetPassword::toMailUsing(function (User $user, string $token): MailMessage {
            $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

            return (new MailMessage)
                ->subject('【シェアハウス】パスワードの再設定')
                ->greeting($user->name.' さん')
                ->line('パスワードの再設定を受け付けました。次のボタンから新しいパスワードを設定してください。')
                ->action('パスワードを再設定する', (string) call_user_func(ResetPassword::$createUrlCallback, $user, $token))
                ->line(sprintf('このリンクの有効期限は %d 分です。', $minutes))
                ->line('心当たりがない場合は、このメールを無視してください。パスワードは変わりません。')
                ->salutation('シェアハウス');
        });
    }
}
