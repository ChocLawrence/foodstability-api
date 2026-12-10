<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateMailingRecipientsTable extends Migration
{
    /**
     * One row per (content item, subscriber) send attempt. content_type is
     * 'mailing' or 'post'; a row with sent=true means the subscriber has
     * received that item, so re-sends and retries never produce duplicates.
     */
    public function up()
    {
        Schema::create('mailing_recipients', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('content_id');
            $table->string('content_type', 20);
            $table->foreignId('subscriber_id')->constrained('subscribers')->cascadeOnDelete();
            $table->boolean('sent')->default(false);
            $table->timestamp('sent_at')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamps();

            $table->unique(['content_id', 'content_type', 'subscriber_id']);
            $table->index(['content_type', 'content_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('mailing_recipients');
    }
}
