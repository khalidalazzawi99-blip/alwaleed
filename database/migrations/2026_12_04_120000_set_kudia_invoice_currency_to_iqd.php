<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('external_invoices')
            ->where('provider', 'kudia')
            ->where('currency', '!=', 'IQD')
            ->update(['currency' => 'IQD']);
    }

    public function down(): void
    {
        // The original currency labels cannot be inferred after normalization.
    }
};
