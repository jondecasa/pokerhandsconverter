<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Big files are converted in the background: the row exists while it is processing, and it keeps the reason
        // when it fails. Every row that exists today is a finished conversion, hence the defaults.
        Schema::table('conversions', function (Blueprint $table) {
            $table->string('status', 20)->default('done')->index();           // processing | done | failed
            $table->unsignedTinyInteger('progress')->default(100);
            $table->string('source_path')->nullable();                         // the upload, kept only until it is converted
            $table->timestamp('started_at')->nullable();                       // set once a worker has taken the job
            $table->string('error_reason', 40)->nullable();
            $table->text('error_message')->nullable();
            $table->decimal('max_big_blind', 12, 4)->nullable();               // for the "upgrade" offer after a stakes failure
        });
    }

    public function down(): void
    {
        Schema::table('conversions', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn(['status', 'progress', 'source_path', 'started_at', 'error_reason', 'error_message', 'max_big_blind']);
        });
    }
};
