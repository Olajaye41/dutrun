<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_visits', function (Blueprint $table): void {
            $table->id();
            $table->timestamp('visited_at')->index();
            $table->string('path', 255)->index();
            $table->string('page_title', 191)->nullable();
            $table->string('referrer_host', 191)->nullable()->index();
            $table->string('source', 80)->nullable()->index();
            $table->string('medium', 80)->nullable();
            $table->string('campaign', 120)->nullable();
            $table->string('session_id', 64)->index();
            $table->string('device_type', 20)->default('unknown');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_visits');
    }
};
