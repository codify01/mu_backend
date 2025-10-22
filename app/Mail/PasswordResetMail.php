<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class PasswordResetMail extends Mailable
{
    use Queueable, SerializesModels;

    public $user;
    public $token;

    public function __construct($user, $token)
    {
        $this->user = $user;
        $this->token = $token;
    }

    public function build()
    {
       $resetUrl = 'https://wellthrixinternational.com/#/resetpassword?token=' . $this->token;

        return $this->subject('Reset Your Password')
            ->view('emails.password_reset')
            ->with([
                'first_name' => $this->user->first_name,
                'resetUrl' => $resetUrl,
            ]);
    }
}
