<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tablas que solo admiten INSERT: la regla vive en la base, no solo en el codigo (RN-09). */
    private array $immutable = ['audit_logs', 'order_status_histories'];

    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('action', 80);
            $table->string('method', 8);
            $table->string('path');
            $table->unsignedSmallInteger('status_code');
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at');
            $table->index(['user_id', 'created_at']);
            $table->index('created_at');
        });

        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            DB::unprepared("CREATE OR REPLACE FUNCTION forbid_change() RETURNS trigger AS \$\$ BEGIN RAISE EXCEPTION 'Registro inmutable'; END; \$\$ LANGUAGE plpgsql;");
        }

        foreach ($this->immutable as $t) {
            foreach (['UPDATE', 'DELETE'] as $op) {
                $name = strtolower("{$t}_no_{$op}");
                if ($driver === 'pgsql') {
                    DB::unprepared("CREATE TRIGGER {$name} BEFORE {$op} ON {$t} FOR EACH ROW EXECUTE FUNCTION forbid_change();");
                } elseif ($driver === 'sqlite') {
                    DB::unprepared("CREATE TRIGGER {$name} BEFORE {$op} ON {$t} BEGIN SELECT RAISE(ABORT, 'Registro inmutable'); END;");
                }
            }
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        foreach ($this->immutable as $t) {
            foreach (['update', 'delete'] as $op) {
                if ($driver === 'pgsql') {
                    DB::unprepared("DROP TRIGGER IF EXISTS {$t}_no_{$op} ON {$t};");
                } elseif ($driver === 'sqlite') {
                    DB::unprepared("DROP TRIGGER IF EXISTS {$t}_no_{$op};");
                }
            }
        }
        Schema::dropIfExists('audit_logs');
        if ($driver === 'pgsql') {
            DB::unprepared('DROP FUNCTION IF EXISTS forbid_change();');
        }
    }
};
