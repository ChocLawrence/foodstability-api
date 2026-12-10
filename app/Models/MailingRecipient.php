<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MailingRecipient extends Model
{
    use HasFactory;

    public const TYPE_MAILING = 'mailing';
    public const TYPE_POST = 'post';

    protected $fillable = [
        'content_id',
        'content_type',
        'subscriber_id',
        'sent',
        'sent_at',
        'error',
    ];

    protected $casts = [
        'sent' => 'boolean',
        'sent_at' => 'datetime',
    ];

    public function subscriber()
    {
        return $this->belongsTo(Subscriber::class);
    }
}
