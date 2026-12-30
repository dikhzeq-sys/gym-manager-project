<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\TestCase;

class MailDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_fr01_and_fr15_render_and_send_both_emails_via_configured_transport(): void
    {
        config(['app.client_url' => 'https://gym.example.test', 'mail.from.address' => 'sender@example.test']);
        if ($port = getenv('GYM_TEST_SMTP_PORT')) {
            config([
                'mail.default' => 'smtp', 'mail.mailers.smtp.scheme' => 'smtp', 'mail.mailers.smtp.url' => null,
                'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => (int) $port,
                'mail.mailers.smtp.username' => null, 'mail.mailers.smtp.password' => null,
            ]);
        }
        $messages = [];
        Event::listen(MessageSent::class, function (MessageSent $event) use (&$messages): void {
            $messages[] = $event->sent->getSymfonySentMessage();
        });

        [$owner, $club, $trainer] = $this->fixture();
        $this->postJson('/api/v1/forgot-password', ['email' => $trainer->email])->assertAccepted();
        $this->actingAs($owner)->postJson("/api/v1/owner/clubs/{$club->id}/trainer-invitations", ['email' => $trainer->email])
            ->assertCreated()->assertJsonMissingPath('data.token');

        $this->assertCount(2, $messages);
        foreach ($messages as $message) {
            $this->assertSame($trainer->email, $message->getEnvelope()->getRecipients()[0]->getAddress());
            $this->assertSame('sender@example.test', $message->getEnvelope()->getSender()->getAddress());
        }
        $reset = $this->linkParameters($messages[0]->getOriginalMessage()->getHtmlBody(), 'https://gym.example.test/reset-password?');
        $invite = $this->linkParameters($messages[1]->getOriginalMessage()->getHtmlBody(), 'https://gym.example.test/trainer/invitation?');
        $this->assertStringContainsString('استعادة', $messages[0]->getOriginalMessage()->getSubject());
        $password = 'New-test-password-15';
        $this->postJson('/api/v1/reset-password', $reset + [
            'password' => $password, 'password_confirmation' => $password,
        ])->assertNoContent();
        $this->actingAs($trainer)->postJson('/api/v1/trainer/invitations/accept', $invite)->assertNoContent();
    }

    public function test_nfr06_transport_failure_is_safe_and_the_invite_can_be_retried(): void
    {
        Mail::extend('broken', fn () => new class extends AbstractTransport
        {
            protected function doSend(SentMessage $message): void
            {
                throw new TransportException('Test transport failure');
            }

            public function __toString(): string
            {
                return 'broken';
            }
        });
        config(['mail.default' => 'broken', 'mail.mailers.broken' => ['transport' => 'broken']]);
        [$owner, $club, $trainer] = $this->fixture();
        $unknown = $this->postJson('/api/v1/forgot-password', ['email' => 'unknown@example.test'])->assertAccepted()->json();
        $this->postJson('/api/v1/forgot-password', ['email' => $trainer->email])->assertAccepted()->assertExactJson($unknown);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $trainer->email]);

        $route = "/api/v1/owner/clubs/{$club->id}/trainer-invitations";
        $this->actingAs($owner)->postJson($route, ['email' => $trainer->email])
            ->assertServiceUnavailable()->assertJsonPath('code', 'mail_unavailable');
        config(['mail.default' => 'array']);
        $this->postJson($route, ['email' => $trainer->email])->assertCreated();
    }

    private function fixture(): array
    {
        $owner = User::factory()->create();
        $club = Club::create(['owner_id' => $owner->id, 'name' => 'نادي', 'address' => 'العنوان', 'city' => 'غزة', 'timezone' => 'Asia/Gaza', 'status' => 'approved']);

        return [$owner, $club, User::factory()->create()];
    }

    private function linkParameters(string $html, string $prefix): array
    {
        $matched = preg_match('/href="('.preg_quote($prefix, '/').'[^"]+)"/', $html, $link);
        $this->assertSame(1, $matched, 'Expected a link to the configured client.');
        parse_str(parse_url(html_entity_decode($link[1]), PHP_URL_QUERY), $parameters);
        $this->assertArrayHasKey('token', $parameters);

        return $parameters;
    }
}
