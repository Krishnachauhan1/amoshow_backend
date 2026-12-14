<?php

use App\Support\SafetySchema;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        SafetySchema::ensure();
    }

    public function down(): void
    {
        // Safety columns and tables stay. Account deletion and reports depend on them.
    }
};
