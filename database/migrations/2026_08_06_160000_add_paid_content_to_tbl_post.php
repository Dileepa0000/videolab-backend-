<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tbl_post', function (Blueprint $table) {
            if (!Schema::hasColumn('tbl_post', 'is_paid')) {
                $table->tinyInteger('is_paid')->default(0)->after('is_pinned');
            }
            if (!Schema::hasColumn('tbl_post', 'video_price')) {
                $table->integer('video_price')->default(0)->after('is_paid');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tbl_post', function (Blueprint $table) {
            if (Schema::hasColumn('tbl_post', 'is_paid')) {
                $table->dropColumn('is_paid');
            }
            if (Schema::hasColumn('tbl_post', 'video_price')) {
                $table->dropColumn('video_price');
            }
        });
    }
};
