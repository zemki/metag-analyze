<?php

namespace App\Mail;

use App\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class VerificationEmail extends Mailable
{
    use Queueable, SerializesModels;

    protected $user;
    protected $emailtext;

    /** The app named in the email: "Metag" or "MART". */
    public string $product;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct(User $user, $emailtext, string $product = 'Metag')
    {
        $this->user = $user;
        $this->emailtext = $emailtext;
        $this->product = $product;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        return $this->markdown('email.setpassword')
            ->with(['user' => $this->user, 'text' => $this->emailtext]);
    }
}
