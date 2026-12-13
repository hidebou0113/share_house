<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The invitation to a new account: a link to set the first password.
 */
class QueuedInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Attempts before the job is recorded as failed.
     */
    public int $tries = 3;

    public function __construct(public readonly string $token) {}

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $days = intdiv((int) config('auth.passwords.invitations.expire'), 60 * 24);

        return (new MailMessage)
            ->subject('【シェアハウス】アカウントのご案内')
            ->greeting($notifiable->name.' さん')
            ->line('シェアハウスのゴミ当番のアカウントを作りました。次のボタンからパスワードを設定してください。')
            ->action('パスワードを設定する', $this->url($notifiable))
            ->line(sprintf('このリンクの有効期限は %d 日です。期限が切れた場合は、管理者に招待の再送を頼んでください。', $days))
            ->line('心当たりがない場合は、このメールを無視してください。')
            ->salutation('シェアハウス');
    }

    /**
     * Built from APP_URL, never from the request, so a forged Host header cannot redirect the token.
     */
    private function url(User $notifiable): string
    {
        $page = $notifiable->isAdmin() ? '/admin/set-password' : '/resident/set-password';
        $query = http_build_query(
            ['token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset()],
            '',
            '&',
            PHP_QUERY_RFC3986,
        );

        return rtrim((string) config('app.url'), '/').$page.'?'.$query;
    }
}
