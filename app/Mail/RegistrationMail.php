<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Models\User;

class RegistrationMail extends Mailable
{
    use Queueable, SerializesModels;

    public $user;
    public $sponsor;
    public $plainPassword;
    public $extra;

    public function __construct(User $user, $sponsor, $plainPassword, $extra = [])
    {
        $this->user = $user;
        $this->sponsor = $sponsor;
        $this->plainPassword = $plainPassword;
        $this->extra = $extra;
    }

    public function build()
    {
        return $this->subject('Welcome to Our Platform')
            ->view('emails.registration')
            ->with([
                'user' => $this->user,
                'sponsor' => $this->sponsor,
                'plainPassword' => $this->plainPassword,
                'stockist' => $this->extra['stockist'] ?? 'N/A',
                'plan_name' => $this->extra['plan_name'] ?? 'N/A',
            ]);
    }
}