<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catalogue FOREVER LIVING PRODUCTS : catégories, produits, documents.
 * Les arguments commerciaux (selling_points) ne doivent contenir que des
 * informations officielles : ce sont les seules que l'IA est autorisée à citer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_category_id')->constrained()->restrictOnDelete();
            $table->string('reference', 40)->unique();
            $table->string('name', 160);
            $table->string('slug', 180)->unique();
            $table->string('image_path')->nullable();
            $table->text('description')->nullable();
            $table->text('composition')->nullable();
            $table->string('format', 80)->nullable();
            $table->decimal('price', 12, 2)->nullable();
            $table->char('currency', 3)->default('XOF');
            $table->boolean('is_available')->default(true);
            $table->json('selling_points')->nullable();
            $table->text('usage_instructions')->nullable();
            $table->string('official_source_url')->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['product_category_id', 'is_available']);
            $table->index('name');
        });

        Schema::create('product_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->string('type', 40)->default('fiche');
            $table->string('path')->nullable();
            $table->string('url')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_documents');
        Schema::dropIfExists('products');
        Schema::dropIfExists('product_categories');
    }
};
