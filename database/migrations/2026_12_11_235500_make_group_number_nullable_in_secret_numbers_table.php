<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('secret_numbers', 'group_number')) {
            Schema::table('secret_numbers', function (Blueprint $table) {
                $table->string('group_number')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('secret_numbers', 'group_number')) {
            DB::table('secret_numbers')->whereNull('group_number')->update(['group_number' => '']);
            Schema::table('secret_numbers', function (Blueprint $table) {
                $table->string('group_number')->nullable(false)->change();
            });
        }
    }
};
