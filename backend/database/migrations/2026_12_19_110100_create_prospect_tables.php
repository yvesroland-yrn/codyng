<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prospects, clients et tout leur historique commercial.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prospect_sources', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            // manual | import | form | campaign | referral | public
            $table->string('type', 20);
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('phone', 32)->nullable();
            $table->string('email')->nullable();
            $table->string('city', 120)->nullable();
            $table->timestamp('first_purchase_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('prospects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('prospect_source_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('referred_by_customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('first_name', 100);
            $table->string('last_name', 100)->nullable();
            $table->string('phone', 32)->nullable();
            // Format E.164 (+2250700000000) : clé de détection des doublons.
            $table->string('phone_normalized', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('city', 120)->nullable();
            $table->char('country', 2)->default('CI');
            $table->string('profession', 120)->nullable();
            $table->json('interests')->nullable();
            $table->text('needs')->nullable();
            $table->string('stage', 30)->default('new');
            $table->string('interest_level', 30)->nullable();
            $table->text('interest_reason')->nullable();
            $table->timestamp('interest_evaluated_at')->nullable();
            // unknown | granted | refused
            $table->string('consent_status', 20)->default('unknown');
            $table->timestamp('consent_at')->nullable();
            $table->boolean('do_not_contact')->default(false);
            $table->timestamp('opted_out_at')->nullable();
            $table->timestamp('last_contacted_at')->nullable();
            $table->timestamp('next_follow_up_at')->nullable();
            $table->string('lost_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['user_id', 'phone_normalized']);
            $table->index(['user_id', 'stage']);
            $table->index(['user_id', 'next_follow_up_at']);
            $table->index(['user_id', 'email']);
            $table->index(['user_id', 'interest_level']);
        });

        Schema::create('prospect_interactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prospect_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // call | whatsapp | email | sms | meeting | stage_change | message_prepared | other
            $table->string('type', 30);
            $table->string('summary', 500)->nullable();
            $table->string('outcome', 120)->nullable();
            $table->timestamp('occurred_at');
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['prospect_id', 'occurred_at']);
            $table->index(['user_id', 'occurred_at']);
        });

        Schema::create('prospect_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prospect_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('prospect_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prospect_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('due_at');
            // follow_up | call | meeting | presentation | other
            $table->string('type', 30)->default('follow_up');
            $table->string('note', 500)->nullable();
            // pending | done | cancelled | suspended
            $table->string('status', 20)->default('pending');
            // manual | ai
            $table->string('origin', 10)->default('manual');
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status', 'due_at']);
            $table->index(['prospect_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prospect_reminders');
        Schema::dropIfExists('prospect_notes');
        Schema::dropIfExists('prospect_interactions');
        Schema::dropIfExists('prospects');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('prospect_sources');
    }
};
