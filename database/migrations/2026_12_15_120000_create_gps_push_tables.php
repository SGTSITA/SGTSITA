<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('gps_push_configs')) {
            Schema::create('gps_push_configs', function (Blueprint $table) {
                $table->id();
                $table->string('gps_identifier', 50)->unique();
                $table->boolean('enabled')->default(false);
                $table->boolean('fallback_rest_enabled')->default(true);
                $table->string('header_name', 64)->default('accessToken');
                $table->text('access_token_encrypted')->nullable();
                $table->boolean('enforce_ip_whitelist')->default(false);
                $table->json('allowed_ips')->nullable();
                $table->json('accepted_data_types')->nullable();
                $table->unsignedSmallInteger('freshness_ttl_minutes')->default(15);
                $table->unsignedSmallInteger('retention_days')->default(15);
                $table->timestamp('last_received_at')->nullable();
                $table->string('last_received_ip', 45)->nullable();
                $table->string('last_data_type', 20)->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });

            DB::table('gps_push_configs')->insert([
                'gps_identifier'        => 'global_gps',
                'enabled'               => false,
                'fallback_rest_enabled' => true,
                'header_name'           => 'accessToken',
                'access_token_encrypted' => null,
                'enforce_ip_whitelist'  => false,
                'allowed_ips'           => json_encode(['163.53.170.38', '119.13.102.160']),
                'accepted_data_types'   => json_encode(['gps', 'heartbeat', 'alarm']),
                'freshness_ttl_minutes' => 15,
                'retention_days'        => 15,
                'created_at'            => now(),
                'updated_at'            => now(),
            ]);
        }

        if (!Schema::hasTable('gps_push_latest_positions')) {
            Schema::create('gps_push_latest_positions', function (Blueprint $table) {
                $table->id();
                $table->string('gps_identifier', 50)->default('global_gps');
                $table->string('imei', 32);
                $table->decimal('lat', 10, 7)->nullable();
                $table->decimal('lng', 10, 7)->nullable();
                $table->smallInteger('speed')->nullable();
                $table->smallInteger('course')->nullable();
                $table->string('position_type', 16)->nullable();
                $table->decimal('external_voltage', 6, 2)->nullable();
                $table->unsignedTinyInteger('battery_capacity')->nullable();
                $table->boolean('acc_status')->nullable();
                $table->unsignedBigInteger('event_time')->nullable();
                $table->unsignedBigInteger('last_heartbeat_at')->nullable();
                $table->timestamp('received_at')->nullable();
                $table->json('raw_payload')->nullable();
                $table->timestamps();

                $table->unique(['gps_identifier', 'imei'], 'uq_gps_push_latest_id_imei');
                $table->index(['gps_identifier', 'event_time'], 'idx_gps_push_latest_id_time');
            });
        }

        if (!Schema::hasTable('gps_push_events')) {
            Schema::create('gps_push_events', function (Blueprint $table) {
                $table->id();
                $table->string('gps_identifier', 50)->default('global_gps');
                $table->string('data_type', 20); // gps | heartbeat | alarm | rejected
                $table->string('imei', 32)->nullable();
                $table->unsignedBigInteger('event_time')->nullable();
                $table->string('alarm_code', 64)->default('');
                $table->unsignedBigInteger('alarm_time')->nullable();
                $table->decimal('lat', 10, 7)->nullable();
                $table->decimal('lng', 10, 7)->nullable();
                $table->smallInteger('speed')->nullable();
                $table->unsignedBigInteger('fence_id')->nullable();
                $table->string('fence_name', 120)->nullable();
                $table->string('source_ip', 45)->nullable();
                $table->unsignedSmallInteger('http_status')->default(200);
                $table->string('status_detail', 255)->nullable();
                $table->json('raw_payload')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['gps_identifier', 'data_type', 'created_at'], 'idx_gps_push_events_type_created');
                $table->index(['imei', 'created_at'], 'idx_gps_push_events_imei_created');
                $table->unique(
                    ['gps_identifier', 'data_type', 'imei', 'event_time', 'alarm_code'],
                    'uq_gps_push_events_dedup'
                );
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gps_push_events');
        Schema::dropIfExists('gps_push_latest_positions');
        Schema::dropIfExists('gps_push_configs');
    }
};
