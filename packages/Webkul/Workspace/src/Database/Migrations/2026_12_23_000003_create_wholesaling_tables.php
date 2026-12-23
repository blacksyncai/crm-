<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Wholesaling for real estate workspaces: distress markers and list stacking on properties, cash buyers with buy boxes,
 * contract terms per deal and each buyer's standing on a deal. Additive only.
 *
 * The buyer-match rubric and the distress / list-stacking ideas follow InsulaCRM (MIT, https://github.com/InsulaCRM/InsulaCRM).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('re_properties', 'distress')) {
            Schema::table('re_properties', function (Blueprint $table) {
                $table->json('distress')->nullable();                                  // marker => true, e.g. {"pre_foreclosure": true}
                $table->unsignedSmallInteger('list_count')->default(0);
                $table->unsignedTinyInteger('motivation')->default(0)->index();       // 0-100, from distress markers and list stacking
            });
        }

        if (! Schema::hasTable('re_buyers')) {
            Schema::create('re_buyers', function (Blueprint $table) {
                $table->increments('id');
                $table->string('name', 150);
                $table->string('company', 150)->nullable();
                $table->string('email', 191)->nullable();
                $table->string('phone', 50)->nullable();
                $table->unsignedInteger('person_id')->nullable()->index();          // CRM contact, when linked
                $table->json('zips')->nullable();
                $table->json('states')->nullable();
                $table->json('property_types')->nullable();
                $table->unsignedBigInteger('price_min')->nullable();
                $table->unsignedBigInteger('price_max')->nullable();
                $table->string('funding', 16)->default('cash');                     // cash, hard_money, either
                $table->unsignedTinyInteger('reliability')->default(100);
                $table->unsignedSmallInteger('closed_count')->default(0);
                $table->unsignedSmallInteger('backed_out_count')->default(0);
                $table->text('notes')->nullable();
                $table->boolean('active')->default(true)->index();
                $table->unsignedInteger('user_id')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('re_deal_terms')) {
            Schema::create('re_deal_terms', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('opportunity_id')->unique();                // Krayin leads.id (a deal)
                $table->unsignedBigInteger('contract_price')->nullable();
                $table->unsignedBigInteger('assignment_fee')->nullable();
                $table->timestamp('contract_signed_at')->nullable();
                $table->unsignedSmallInteger('due_diligence_hours')->default(48);
                $table->unsignedInteger('buyer_id')->nullable();
                $table->string('title_company', 150)->nullable();
                $table->date('closing_date')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('re_deal_buyers')) {
            Schema::create('re_deal_buyers', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('opportunity_id')->index();
                $table->unsignedInteger('buyer_id');
                $table->foreign('buyer_id')->references('id')->on('re_buyers')->onDelete('cascade');
                $table->string('status', 16);                                       // drafted, interested, passed, backed_out, assigned
                $table->unsignedTinyInteger('score')->nullable();
                $table->timestamps();
                $table->unique(['opportunity_id', 'buyer_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('re_deal_buyers');
        Schema::dropIfExists('re_deal_terms');
        Schema::dropIfExists('re_buyers');
        if (Schema::hasColumn('re_properties', 'distress')) {
            Schema::table('re_properties', function (Blueprint $table) {
                $table->dropIndex(['motivation']);
                $table->dropColumn(['distress', 'list_count', 'motivation']);
            });
        }
    }
};
