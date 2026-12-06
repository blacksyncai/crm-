<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('workspace_lead_statuses', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->string('color', 20)->default('#64748b');
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        $now = now();

        DB::table('workspace_lead_statuses')->insert([
            ['name' => 'Potential', 'color' => '#64748b', 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Interested', 'color' => '#0ea5e9', 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Qualified', 'color' => '#8b5cf6', 'sort_order' => 3, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Customer', 'color' => '#16a34a', 'sort_order' => 4, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Not Interested', 'color' => '#f97316', 'sort_order' => 5, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Bad Fit', 'color' => '#dc2626', 'sort_order' => 6, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('workspace_lead_statuses');
    }
};
