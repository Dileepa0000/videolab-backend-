<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Adds Webex Pay payment gateway configuration columns to tbl_settings.
     * Keys are stored encrypted (AES-256 via Laravel Crypt) — never in plaintext.
     */
    public function up(): void
    {
        Schema::table('tbl_settings', function (Blueprint $table) {
            // Master on/off toggle — Admin Panel switch
            $table->tinyInteger('webexpay_status')->default(0)->after('is_withdrawal_on')
                  ->comment('0 = disabled, 1 = enabled');

            // API credentials — stored encrypted at rest
            $table->text('webexpay_api_key')->nullable()->after('webexpay_status')
                  ->comment('Encrypted Webex Pay API key');

            $table->text('webexpay_secret_key')->nullable()->after('webexpay_api_key')
                  ->comment('Encrypted Webex Pay secret key');

            $table->text('webexpay_webhook_secret')->nullable()->after('webexpay_secret_key')
                  ->comment('Encrypted webhook signing secret for HMAC verification');

            // Sandbox vs Live mode
            $table->string('webexpay_mode', 10)->default('sandbox')->after('webexpay_webhook_secret')
                  ->comment('sandbox | live');

            // Optional: custom API endpoint (allows future flexibility without code changes)
            $table->string('webexpay_endpoint_url', 500)->nullable()->after('webexpay_mode')
                  ->comment('Webex Pay API base URL (e.g. https://api.webexpay.com/v1)');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tbl_settings', function (Blueprint $table) {
            $table->dropColumn([
                'webexpay_status',
                'webexpay_api_key',
                'webexpay_secret_key',
                'webexpay_webhook_secret',
                'webexpay_mode',
                'webexpay_endpoint_url',
            ]);
        });
    }
};
