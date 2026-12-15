<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('meta_template_id')->nullable();
            $table->string('name');
            $table->string('language', 15)->default('en');
            $table->string('category'); // MARKETING | UTILITY | AUTHENTICATION
            $table->string('status')->default('DRAFT'); // DRAFT | PENDING | APPROVED | REJECTED | PAUSED | DISABLED
            $table->string('header_type')->nullable(); // TEXT | DOCUMENT | IMAGE | VIDEO
            $table->string('header_text')->nullable();
            $table->text('body');
            $table->string('footer')->nullable();
            $table->json('components')->nullable(); // raw components as returned by Meta
            $table->string('rejection_reason')->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'name', 'language']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_templates');
    }
};
