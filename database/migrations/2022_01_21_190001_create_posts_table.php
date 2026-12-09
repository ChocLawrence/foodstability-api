<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreatePostsTable extends Migration
{
     /**
     * Run the migrations.
     *
     * @return void
     */
     public function up()
     {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('posts');
         Schema::create('posts', function (Blueprint $table) {
             $table->bigIncrements('id');
             $table->string('slug')->unique();
             $table->string('date');
             $table->text('title');
             $table->text('author');
             $table->text('abstract');
             $table->text('practical');
             $table->string('keywords');
             $table->string('volume');
             $table->string('issue');
             $table->string('doi')->nullable();
             $table->integer('view_count')->default(0);
             $table->longText('image')->nullable();
             $table->longText('pdf')->nullable();
             $table->foreignId('category_id')
             ->constrained('categories')
             ->onDelete('cascade');
             // No FK: 28 imported articles belong to an uploader account that was
             // deleted on the old MySQL host. They must keep their user_id, and
             // removing a user must not delete published articles.
             $table->unsignedBigInteger('user_id')->index();
             $table->timestamps();
         });
         Schema::enableForeignKeyConstraints();
     }
 
     /**
      * Reverse the migrations.
      *
      * @return void
      */
     public function down()
     {
         Schema::disableForeignKeyConstraints();
         Schema::dropIfExists('posts');
         Schema::enableForeignKeyConstraints();
     }
}
