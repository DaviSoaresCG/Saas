<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_contacts', function (Blueprint $table) {
            $table->id();
            $table->string('contact_name');
            $table->string('company_name');
            $table->string('company_name_normalized')->unique();
            $table->string('primary_phone', 32);
            $table->string('primary_phone_digits', 20)->unique();
            $table->string('secondary_phone', 40)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('website', 500)->nullable();
            $table->string('source', 100)->default('Google Maps');
            $table->string('tag', 100)->default('lista-maps')->index();
            $table->string('niche', 120)->nullable()->index();

            $table->string('owner_name')->nullable();
            $table->string('owner_confidence', 20)->nullable()->index();
            $table->string('owner_source')->nullable();

            $table->string('instagram_handle', 120)->nullable();
            $table->boolean('instagram_active_30d')->nullable();
            $table->string('cnpj', 24)->nullable();
            $table->decimal('google_rating', 2, 1)->nullable();
            $table->unsignedInteger('google_reviews_count')->nullable();
            $table->string('has_website', 20)->default('Não')->index();
            $table->string('google_maps_url', 1000)->nullable();
            $table->string('review_customer_name', 120)->nullable();
            $table->string('review_praised_service', 255)->nullable();

            $table->string('status', 30)->default('novo')->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_contacts');
    }
};
