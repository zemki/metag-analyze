<?php

namespace Tests\Feature;

use App\Mail\VerificationEmail;
use App\User;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The password email names the app the participant registered in: MART
 * participants read "MART", MeTag participants "Metag".
 */
class MartPasswordEmailTest extends TestCase
{
    private function registerInMart(): void
    {
        Mail::fake();
        $this->postJson('/api/mobile/auth/check-email', ['email' => 'mart-mail@example.com']);
        $this->postJson('/api/mobile/auth/send-password-setup', ['email' => 'mart-mail@example.com'])->assertOk();
    }

    /** @test */
    public function mart_registration_sends_the_mart_email()
    {
        $this->registerInMart();

        Mail::assertSent(VerificationEmail::class, fn (VerificationEmail $mail) => $mail->product === 'MART');
    }

    /** @test */
    public function the_mart_email_says_mart()
    {
        $html = (new VerificationEmail(User::factory()->make(), config('utilities.martEmailText'), 'MART'))->render();

        $this->assertStringContainsString('Set MART Password', $html);
    }

    /** @test */
    public function the_mart_email_does_not_say_metag()
    {
        $html = (new VerificationEmail(User::factory()->make(), config('utilities.martEmailText'), 'MART'))->render();

        $this->assertStringNotContainsString('Metag', $html);
    }

    /** @test */
    public function the_metag_email_still_says_metag()
    {
        $html = (new VerificationEmail(User::factory()->make(), config('utilities.emailDefaultText')))->render();

        $this->assertStringContainsString('Set Metag Password', $html);
    }
}
