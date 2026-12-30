<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\ServiceProvider;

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
        ResetPassword::toMailUsing(function (User $user, string $token): MailMessage {
            $url = rtrim(config('app.client_url') ?: config('app.url'), '/')
                .'/reset-password?'.http_build_query(['token' => $token, 'email' => $user->email]);

            return (new MailMessage)
                ->subject('استعادة كلمة المرور في Gym Manager')
                ->greeting('مرحبًا')
                ->line('تلقينا طلبًا لاستعادة كلمة مرور حسابك.')
                ->action('تعيين كلمة مرور جديدة', $url)
                ->line('لرابط الاستعادة صلاحية محدودة. إذا لم تطلب الاستعادة، يمكنك تجاهل الرسالة.')
                ->salutation('فريق Gym Manager');
        });
    }
}
