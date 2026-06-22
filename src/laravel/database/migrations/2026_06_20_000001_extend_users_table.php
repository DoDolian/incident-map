<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'role')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('role')->default('guest')->after('password');
            });
        }

        if (! Schema::hasColumn('users', 'organization_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->foreignId('organization_id')->nullable()->after('role')->constrained()->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('users', 'invited_by')) {
            Schema::table('users', function (Blueprint $table) {
                $table->foreignId('invited_by')->nullable()->after('organization_id')->constrained('users')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('users', 'agreed_to_privacy')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('agreed_to_privacy')->default(false)->after('invited_by');
            });
        }

        if (! Schema::hasColumn('users', 'phone')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('phone')->nullable()->after('agreed_to_privacy');
            });
        }

        if (! Schema::hasColumn('users', 'last_active_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('last_active_at')->nullable()->after('phone');
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('password')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'organization_id')) {
                $table->dropForeign(['organization_id']);
            }
            if (Schema::hasColumn('users', 'invited_by')) {
                $table->dropForeign(['invited_by']);
            }
        });

        $columns = array_filter([
            Schema::hasColumn('users', 'role') ? 'role' : null,
            Schema::hasColumn('users', 'organization_id') ? 'organization_id' : null,
            Schema::hasColumn('users', 'invited_by') ? 'invited_by' : null,
            Schema::hasColumn('users', 'agreed_to_privacy') ? 'agreed_to_privacy' : null,
            Schema::hasColumn('users', 'phone') ? 'phone' : null,
            Schema::hasColumn('users', 'last_active_at') ? 'last_active_at' : null,
        ]);

        if ($columns !== []) {
            Schema::table('users', function (Blueprint $table) use ($columns) {
                $table->dropColumn(array_values($columns));
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('password')->nullable(false)->change();
        });
    }
};
