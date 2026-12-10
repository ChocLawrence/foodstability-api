<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Mailing extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_SENT = 'sent';

    protected $fillable = [
        'subject',
        'title',
        'message',
        'image_url',
        'status',
        'sent_count',
        'created_by',
    ];

    protected $casts = [
        'sent_count' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function recipients()
    {
        return $this->hasMany(MailingRecipient::class, 'content_id')
            ->where('content_type', MailingRecipient::TYPE_MAILING);
    }
}
