<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Call history from the call center (one row per call, filled by the «call.ended» webhook and a one-time import). */
class CreateVoipCallsTable extends Migration
{
    public function up()
    {
        if (Schema::hasTable('voip_calls')) {
            return;
        }
        Schema::create('voip_calls', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('call_id', 64)->unique();
            $table->string('phone', 30)->index();
            $table->string('direction', 10);            // inbound | outbound
            $table->string('status', 20);               // answered | missed | voicemail | transferred
            $table->string('status_label', 40)->nullable();
            $table->boolean('short_call')->default(false);
            $table->string('queue', 120)->nullable();
            $table->string('operator_ext', 20)->nullable();
            $table->string('operator_name', 120)->nullable();
            $table->string('called_number', 30)->nullable();
            $table->boolean('is_callback')->default(false);
            $table->timestamp('started_at')->nullable()->index();
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('wait_seconds')->default(0);
            $table->unsignedInteger('talk_seconds')->default(0);
            $table->boolean('has_recording')->default(false);
            $table->decimal('survey_score', 3, 1)->nullable();
            $table->text('summary')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        // Intentionally empty: call history is real data and is never dropped by a rollback.
    }
}
