<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Campagnes, messages commerciaux, ventes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->text('objective')->nullable();
            $table->text('target_audience')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            // draft | active | paused | completed
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('target_conversions')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'status']);
        });

        Schema::create('campaign_product', function (Blueprint $table) {
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->primary(['campaign_id', 'product_id']);
        });

        Schema::create('campaign_prospects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('prospect_id')->constrained()->cascadeOnDelete();
            // targeted | contacted | interested | converted | declined
            $table->string('status', 20)->default('targeted');
            $table->timestamp('contacted_at')->nullable();
            $table->timestamp('converted_at')->nullable();
            $table->timestamps();

            $table->unique(['campaign_id', 'prospect_id']);
        });

        Schema::create('message_templates', function (Blueprint $table) {
            $table->id();
            // null = modèle global géré par l'administrateur
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('type', 40);
            $table->string('tone', 30);
            $table->string('channel', 20)->default('whatsapp');
            $table->text('body');
            $table->timestamps();

            $table->index(['type', 'tone']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('prospect_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 40);
            $table->string('tone', 30);
            $table->string('channel', 20)->default('whatsapp');
            $table->text('body');
            $table->boolean('generated_by_ai')->default(false);
            // draft | copied | opened_whatsapp | sent_confirmed
            $table->string('status', 20)->default('draft');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['prospect_id', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('prospect_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('sold_at');
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->char('currency', 3)->default('XOF');
            // confirmed | cancelled
            $table->string('status', 20)->default('confirmed');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'sold_at']);
            $table->index(['campaign_id', 'sold_at']);
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 12, 2);
            $table->decimal('line_total', 14, 2);
            $table->timestamps();

            $table->index('product_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('message_templates');
        Schema::dropIfExists('campaign_prospects');
        Schema::dropIfExists('campaign_product');
        Schema::dropIfExists('campaigns');
    }
};
