<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('site_visits')) {
            Schema::table('site_visits', function (Blueprint $table): void {
                if (!Schema::hasColumn('site_visits', 'duration_seconds')) {
                    $table->unsignedInteger('duration_seconds')->default(0)->after('device_type');
                }
                if (!Schema::hasColumn('site_visits', 'scroll_depth')) {
                    $table->unsignedTinyInteger('scroll_depth')->default(0)->after('duration_seconds');
                }
            });
        }

        if (!Schema::hasTable('site_form_events')) {
            Schema::create('site_form_events', function (Blueprint $table): void {
                $table->id();
                $table->timestamp('visited_at')->index();
                $table->string('path', 255)->index();
                $table->string('session_id', 64)->index();
                $table->string('form_id', 100)->nullable()->index();
                $table->string('form_name', 100)->nullable();
                $table->json('fields_filled')->nullable();
                $table->json('field_times')->nullable();
                $table->string('last_field', 100)->nullable();
                $table->unsignedInteger('total_time_seconds')->default(0);
                $table->boolean('is_submitted')->default(false)->index();
                $table->boolean('is_abandoned')->default(false)->index();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('web_push_subscriptions')) {
            Schema::create('web_push_subscriptions', function (Blueprint $table): void {
                $table->id();
                $table->string('session_id', 64)->nullable()->index();
                $table->text('endpoint');
                $table->string('endpoint_hash', 64)->unique();
                $table->text('p256dh');
                $table->text('auth');
                $table->string('user_agent', 255)->nullable();
                $table->string('device_type', 20)->default('unknown');
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('web_push_notifications')) {
            Schema::create('web_push_notifications', function (Blueprint $table): void {
                $table->id();
                $table->string('title', 191);
                $table->text('body');
                $table->string('icon', 255)->nullable();
                $table->string('url', 255)->nullable();
                $table->string('target', 50)->default('all');
                $table->unsignedBigInteger('sent_by')->nullable()->index();
                $table->unsignedInteger('sent_count')->default(0);
                $table->unsignedInteger('success_count')->default(0);
                $table->unsignedInteger('failure_count')->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('web_push_notifications');
        Schema::dropIfExists('web_push_subscriptions');
        Schema::dropIfExists('site_form_events');

        if (Schema::hasTable('site_visits')) {
            Schema::table('site_visits', function (Blueprint $table): void {
                if (Schema::hasColumn('site_visits', 'scroll_depth')) {
                    $table->dropColumn('scroll_depth');
                }
                if (Schema::hasColumn('site_visits', 'duration_seconds')) {
                    $table->dropColumn('duration_seconds');
                }
            });
        }
    }
};
