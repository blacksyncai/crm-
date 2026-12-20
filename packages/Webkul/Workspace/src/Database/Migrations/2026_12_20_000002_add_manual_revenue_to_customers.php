<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspace_customers', function (Blueprint $t) {
            $t->unsignedBigInteger('mrr_minor')->nullable()->after('started_at');
            $t->char('currency', 3)->default('USD')->after('mrr_minor');
            $t->date('renews_at')->nullable()->after('currency');
            $t->text('notes')->nullable()->after('renews_at');
        });
        Schema::create('workspace_customer_payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('customer_id');
            $t->foreign('customer_id')->references('id')->on('workspace_customers')->cascadeOnDelete();
            $t->unsignedBigInteger('amount_minor');
            $t->char('currency', 3)->default('USD');
            $t->date('paid_at')->index();
            $t->string('method', 30)->nullable();
            $t->string('note', 255)->nullable();
            $t->unsignedInteger('user_id')->nullable();
            $t->timestamps();
            $t->index(['customer_id', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_customer_payments');
        Schema::table('workspace_customers', function (Blueprint $t) {
            $t->dropColumn(['mrr_minor', 'currency', 'renews_at', 'notes']);
        });
    }
};
