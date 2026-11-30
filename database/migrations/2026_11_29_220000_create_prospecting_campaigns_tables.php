<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prospecting_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->json('niches');
            $table->string('region')->default('Palmas e entorno, Tocantins');
            $table->unsignedInteger('target_count')->default(25);
            $table->unsignedInteger('pilot_count')->default(5);
            $table->unsignedBigInteger('budget_cap_micro')->default(800000);
            $table->string('status', 30)->default('pending')->index();
            $table->unsignedBigInteger('spent_micro')->default(0);
            $table->unsignedInteger('valid_created_count')->default(0);
            $table->unsignedInteger('discarded_count')->default(0);
            $table->json('discard_reasons_summary')->nullable();
            $table->json('candidate_pool')->nullable();
            $table->json('executed_queries')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::table('crm_contacts', function (Blueprint $table) {
            $table->foreignId('campaign_id')
                ->nullable()
                ->after('review_praised_service')
                ->constrained('prospecting_campaigns')
                ->nullOnDelete();
        });

        Schema::create('prospecting_candidates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('prospecting_campaigns')->cascadeOnDelete();
            $table->string('company_name');
            $table->string('company_name_normalized')->index();
            $table->string('google_maps_url', 1000)->nullable();
            $table->string('niche', 120)->nullable();
            $table->string('has_website', 20)->nullable();
            $table->string('status', 20)->index();
            $table->string('discard_reason', 255)->nullable();
            $table->foreignId('contact_id')->nullable()->constrained('crm_contacts')->nullOnDelete();
            $table->unsignedBigInteger('cost_micro')->default(0);
            $table->timestamps();

            $table->unique(['campaign_id', 'company_name_normalized'], 'prospecting_candidates_campaign_company_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prospecting_candidates');

        Schema::table('crm_contacts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('campaign_id');
        });

        Schema::dropIfExists('prospecting_campaigns');
    }
};
