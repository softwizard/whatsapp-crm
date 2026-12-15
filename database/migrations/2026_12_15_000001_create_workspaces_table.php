<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspaces', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('timezone')->default('UTC');
            $table->string('currency', 3)->default('USD');
            $table->string('locale', 10)->default('en');
            $table->string('status')->default('active'); // active | suspended

            // WhatsApp connection (filled by Embedded Signup)
            $table->string('waba_id')->nullable();
            $table->string('phone_number_id')->nullable()->unique();
            $table->string('display_phone_number')->nullable();
            $table->text('access_token')->nullable(); // encrypted cast
            $table->string('quality_rating')->nullable(); // GREEN | YELLOW | RED
            $table->string('messaging_limit_tier')->nullable();
            $table->timestamp('whatsapp_connected_at')->nullable();

            // Per-workspace configuration
            $table->json('opt_out_keywords')->nullable();
            $table->json('contact_statuses')->nullable();
            $table->json('custom_fields')->nullable(); // [{key,label}]
            $table->unsignedInteger('daily_cold_send_cap')->default(50);
            $table->unsignedInteger('max_seats')->default(5);
            $table->unsignedInteger('max_contacts')->default(5000);
            $table->unsignedInteger('max_bulk_sends_per_month')->default(10000);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('workspace_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $table->string('role')->default('agent')->after('password'); // admin | agent
            $table->boolean('is_super_admin')->default(false)->after('role');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('workspace_id');
            $table->dropColumn(['role', 'is_super_admin']);
        });
        Schema::dropIfExists('workspaces');
    }
};
