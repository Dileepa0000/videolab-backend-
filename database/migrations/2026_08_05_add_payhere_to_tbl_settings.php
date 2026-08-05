<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Adds PayHere gateway configuration fields to tbl_settings.
     */
    public function up(): void
    {
        Schema::table('tbl_settings', function (Blueprint $table) {
            $table->tinyInteger('payhere_status')->default(0)->after('webexpay_endpoint_url');
            $table->text('payhere_merchant_id')->nullable()->after('payhere_status');
            $table->text('payhere_merchant_secret')->nullable()->after('payhere_merchant_id');
            $table->string('payhere_mode', 20)->default('sandbox')->after('payhere_merchant_secret');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tbl_settings', function (Blueprint $table) {
            $table->dropColumn([
                'payhere_status',
                'payhere_merchant_id',
                'payhere_merchant_secret',
                'payhere_mode',
            ]);
        });
    }
};
