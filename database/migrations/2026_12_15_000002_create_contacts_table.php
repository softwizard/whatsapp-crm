<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('phone', 20); // E.164, e.g. +923001234567
            $table->string('country_code', 2)->nullable(); // ISO region, e.g. PK
            $table->string('company')->nullable();
            $table->string('email')->nullable();
            $table->string('status')->nullable();
            $table->json('tags')->nullable();
            $table->json('custom_fields')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();

            $table->timestamp('opted_in_at')->nullable();
            $table->string('opt_in_source')->nullable(); // imported | form | qr | ad | inbound | manual
            $table->timestamp('opted_out_at')->nullable();

            $table->timestamp('last_inbound_at')->nullable(); // opens the 24h window
            $table->timestamp('last_contacted_at')->nullable();
            $table->unsignedInteger('unread_count')->default(0);
            $table->timestamps();

            $table->unique(['workspace_id', 'phone']);
            $table->index(['workspace_id', 'last_inbound_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contacts');
    }
};
