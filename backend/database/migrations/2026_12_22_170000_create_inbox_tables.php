<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Boîte de réception (Telegram, WhatsApp, e-mail) et commandes prises par
 * l'agent client.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbox_channels', function (Blueprint $table) {
            $table->id();
            // Identifiant public utilisé dans l'adresse du webhook.
            $table->uuid('uuid')->unique();
            // Responsable : ses prospects, commandes et rendez-vous sont alimentés.
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // telegram | whatsapp | email
            $table->string('type', 20);
            $table->string('name', 120);
            // JSON chiffré avec APP_KEY (cast "encrypted:array"), jamais renvoyé.
            $table->text('credentials')->nullable();
            // Nom du robot, numéro affiché ou adresse e-mail.
            $table->string('address')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('auto_reply')->default(false);
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->json('sync_state')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('inbox_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inbox_channel_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Effacer un prospect (droit à l'oubli) efface aussi ses échanges.
            $table->foreignId('prospect_id')->nullable()->constrained()->cascadeOnDelete();
            // Identifiant du client sur le canal : chat Telegram, numéro WhatsApp, e-mail.
            $table->string('external_id', 190);
            // WhatsApp : identifiant propre à l'entreprise (BSUID), présent même sans numéro.
            $table->string('alt_external_id', 190)->nullable();
            $table->string('contact_name', 160)->nullable();
            $table->string('contact_phone', 32)->nullable();
            $table->string('contact_handle', 190)->nullable();
            $table->string('subject')->nullable();
            $table->boolean('agent_enabled')->default(true);
            $table->boolean('needs_human')->default(false);
            $table->string('needs_human_reason', 300)->nullable();
            $table->unsignedInteger('unread_count')->default(0);
            $table->string('last_message_preview', 200)->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('last_inbound_at')->nullable();
            $table->timestamps();

            $table->unique(['inbox_channel_id', 'external_id']);
            $table->index(['inbox_channel_id', 'alt_external_id']);
            $table->index(['user_id', 'last_message_at']);
        });

        Schema::create('inbox_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inbox_conversation_id')->constrained()->cascadeOnDelete();
            // customer | agent | human | system
            $table->string('author', 20);
            $table->foreignId('sent_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('external_id', 190)->nullable();
            $table->text('body');
            // received | sent | failed
            $table->string('status', 20);
            $table->string('error', 500)->nullable();
            // Messages du client : null tant que l'agent ne l'a pas traité.
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            // Un même message livré deux fois par la plateforme n'est gardé qu'une fois.
            $table->unique(['inbox_conversation_id', 'external_id']);
            $table->index(['author', 'processed_at', 'created_at']);
        });

        Schema::create('customer_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inbox_conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('prospect_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('sale_id')->nullable()->constrained()->nullOnDelete();
            // draft | new | confirmed | delivered | cancelled
            $table->string('status', 20)->default('draft');
            $table->string('customer_name', 160);
            $table->string('customer_phone', 32);
            // delivery | pickup
            $table->string('fulfilment', 20)->default('delivery');
            $table->string('delivery_zone', 120)->nullable();
            $table->string('delivery_address', 500)->nullable();
            // null = frais à confirmer par un conseiller
            $table->decimal('delivery_fee', 12, 2)->nullable();
            $table->decimal('subtotal', 14, 2);
            $table->char('currency', 3)->default('XOF');
            $table->text('notes')->nullable();
            // Dernier message du client au moment du récapitulatif : le « oui » doit être postérieur.
            $table->unsignedBigInteger('prepared_after_message_id')->nullable();
            $table->timestamp('customer_confirmed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status', 'created_at']);
        });

        Schema::create('customer_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 12, 2);
            $table->decimal('line_total', 14, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_order_items');
        Schema::dropIfExists('customer_orders');
        Schema::dropIfExists('inbox_messages');
        Schema::dropIfExists('inbox_conversations');
        Schema::dropIfExists('inbox_channels');
    }
};
