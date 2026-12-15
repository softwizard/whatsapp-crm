<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->string('direction', 3); // in | out
            $table->string('type', 20); // text | template | document | image | video | audio | sticker | other
            $table->text('body')->nullable();
            $table->string('template_name')->nullable();
            $table->string('template_language', 15)->nullable();
            $table->json('template_params')->nullable();
            $table->string('media_path')->nullable(); // our own storage
            $table->string('media_mime')->nullable();
            $table->string('media_filename')->nullable();
            $table->string('meta_media_id')->nullable();
            $table->string('meta_message_id')->nullable()->index();
            $table->string('status', 20)->default('queued'); // queued | sent | delivered | read | failed | received
            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['contact_id', 'created_at']);
            $table->index(['campaign_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
