<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Индексы VCI, TCI, SPI-3, SEI, SMCI, CDI и слои VCI и TCI. У старых анализов колонки пустые.
     */
    public function up(): void
    {
        Schema::table('analyses', function (Blueprint $table) {
            $table->jsonb('indices')->nullable();
            $table->jsonb('index_series')->nullable();
            $table->string('vci_layer_path')->nullable();
            $table->string('tci_layer_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('analyses', function (Blueprint $table) {
            $table->dropColumn(['indices', 'index_series', 'vci_layer_path', 'tci_layer_path']);
        });
    }
};
