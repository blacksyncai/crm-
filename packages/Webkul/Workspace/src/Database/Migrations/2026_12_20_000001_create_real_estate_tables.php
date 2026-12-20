<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Real Estate workspace: properties and their history, lists, comparables, deal analyses and provider usage.
 * Additive only. Every workspace has its own database, so rows never cross workspaces.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('re_properties', function (Blueprint $table) {
            $table->increments('id');
            $table->string('source', 24)->default('manual');            // demo, rentcast, csv, manual
            $table->string('provider_id', 191)->nullable();
            $table->boolean('is_demo')->default(false)->index();
            $table->string('address_line', 191);
            $table->string('unit', 40)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('state', 2)->nullable();
            $table->string('zip', 10)->nullable()->index();
            $table->string('county', 120)->nullable();
            $table->string('fips', 5)->nullable();
            $table->string('apn', 64)->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->string('property_type', 40)->nullable();
            $table->decimal('beds', 4, 1)->nullable();
            $table->decimal('baths', 4, 1)->nullable();
            $table->unsignedInteger('sqft')->nullable();
            $table->unsignedInteger('lot_sqft')->nullable();
            $table->unsignedSmallInteger('year_built')->nullable();
            $table->json('owner_names')->nullable();
            $table->string('owner_type', 24)->nullable();                // individual, organization, trust, unknown
            $table->json('owner_mailing')->nullable();
            $table->boolean('owner_occupied')->nullable();
            $table->date('last_sale_date')->nullable();
            $table->unsignedBigInteger('last_sale_price')->nullable();
            $table->unsignedBigInteger('est_value')->nullable();
            $table->unsignedBigInteger('est_value_low')->nullable();
            $table->unsignedBigInteger('est_value_high')->nullable();
            $table->date('est_value_as_of')->nullable();
            $table->unsignedInteger('rent_estimate')->nullable();
            $table->unsignedBigInteger('assessed_value')->nullable();
            $table->unsignedSmallInteger('assessed_year')->nullable();
            $table->string('listing_status', 24)->nullable();            // active, pending, sold, withdrawn, expired, canceled
            $table->unsignedBigInteger('list_price')->nullable();
            $table->date('listed_at')->nullable();
            $table->timestamp('listing_as_of')->nullable();
            $table->json('boundary')->nullable();                        // GeoJSON polygon from a parcel provider
            $table->json('fields')->nullable();                          // per-field provenance: source, as_of, kind, confidence
            $table->unsignedInteger('organization_id')->nullable()->index(); // CRM lead (company) this property belongs to
            $table->unsignedInteger('person_id')->nullable()->index();       // CRM contact (owner)
            $table->unsignedInteger('opportunity_id')->nullable()->index();  // CRM opportunity (Krayin leads.id)
            $table->timestamp('saved_at')->nullable();
            $table->unsignedInteger('user_id')->nullable();
            $table->timestamp('refreshed_at')->nullable();
            $table->timestamps();
            $table->unique(['source', 'provider_id']);
            $table->index(['lat', 'lng']);
            $table->index(['is_demo', 'lat', 'lng']);
        });

        Schema::create('re_property_events', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('property_id');
            $table->foreign('property_id')->references('id')->on('re_properties')->onDelete('cascade');
            $table->date('event_date')->nullable();
            $table->string('kind', 24);                                  // sale, transfer, listed, delisted, price_change, mortgage, assessment
            $table->unsignedBigInteger('price')->nullable();
            $table->boolean('arms_length')->nullable();                  // null = not reported
            $table->string('source', 24);
            $table->string('document_ref', 120)->nullable();
            $table->json('data')->nullable();
            $table->timestamps();
            $table->unique(['property_id', 'kind', 'event_date', 'source'], 're_events_unique');
        });

        Schema::create('re_property_comps', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('property_id');
            $table->foreign('property_id')->references('id')->on('re_properties')->onDelete('cascade');
            $table->string('source', 24);
            $table->string('basis', 16);                                 // sale (recorded price) or listing (asking price)
            $table->string('address', 191);
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->decimal('beds', 4, 1)->nullable();
            $table->decimal('baths', 4, 1)->nullable();
            $table->unsignedInteger('sqft')->nullable();
            $table->unsignedBigInteger('price')->nullable();
            $table->date('event_date')->nullable();
            $table->decimal('distance_mi', 6, 2)->nullable();
            $table->string('status', 24)->nullable();
            $table->boolean('excluded')->default(false);
            $table->json('data')->nullable();
            $table->timestamps();
        });

        Schema::create('re_lists', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 120);
            $table->json('filters')->nullable();
            $table->unsignedInteger('user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('re_list_members', function (Blueprint $table) {
            $table->unsignedInteger('list_id');
            $table->foreign('list_id')->references('id')->on('re_lists')->onDelete('cascade');
            $table->unsignedInteger('property_id');
            $table->foreign('property_id')->references('id')->on('re_properties')->onDelete('cascade');
            $table->unsignedInteger('added_by')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->primary(['list_id', 'property_id']);
        });

        Schema::create('re_deal_analyses', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('property_id');
            $table->foreign('property_id')->references('id')->on('re_properties')->onDelete('cascade');
            $table->unsignedInteger('opportunity_id')->nullable()->index();
            $table->unsignedSmallInteger('version');
            $table->json('inputs');
            $table->json('results');
            $table->string('status', 24)->default('draft');              // draft, approved, offer_sent, accepted, declined
            $table->text('notes')->nullable();
            $table->unsignedInteger('user_id')->nullable();
            $table->unsignedInteger('approved_by')->nullable();
            $table->timestamps();
            $table->unique(['property_id', 'version']);
        });

        Schema::create('re_provider_usage', function (Blueprint $table) {
            $table->increments('id');
            $table->string('provider', 32);
            $table->string('endpoint', 64);
            $table->unsignedSmallInteger('units')->default(1);
            $table->string('status', 16);                                // ok, error, blocked
            $table->unsignedInteger('user_id')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['provider', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['re_provider_usage', 're_deal_analyses', 're_list_members', 're_lists', 're_property_comps', 're_property_events', 're_properties'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
