<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $exists = DB::table('languages')->where('code', 'en')->exists();
        if (!$exists) {
            DB::table('languages')->insert([
                'title' => 'English',
                'code' => 'en',
                'localized_title' => 'English',
                'csv_file' => 'assets/csv/english.csv',
                'status' => 1,
                'is_default' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('languages')->where('code', 'en')->delete();
    }
};
