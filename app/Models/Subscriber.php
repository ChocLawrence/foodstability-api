<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Subscriber extends Model
{
    use HasFactory;

    protected $hidden = ['unsubscribe_token'];

    public function mailingRecipients()
    {
        return $this->hasMany(MailingRecipient::class);
    }

    /**
     * Permanent token for this subscriber's unsubscribe link (created on first use).
     */
    public function unsubscribeToken(): string
    {
        if (!$this->unsubscribe_token) {
            $this->unsubscribe_token = Str::random(64);
            $this->save();
        }

        return $this->unsubscribe_token;
    }

    public function unsubscribeUrl(): string
    {
        return rtrim(config('app.url'), '/') . '/unsubscribe/' . $this->unsubscribeToken();
    }
}
