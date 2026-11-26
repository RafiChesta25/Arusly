<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();

            $table->string('phone', 20)
                ->nullable()
                ->unique('users_phone_unique')
                ->after('email');

            $table->timestamp('phone_verified_at')
                ->nullable()
                ->after('phone');
        });

        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement("
                ALTER TABLE `users`
                ADD CONSTRAINT `users_contact_method_check`
                CHECK (
                    (
                        `email` IS NOT NULL
                        AND CHAR_LENGTH(TRIM(`email`)) > 0
                    )
                    OR
                    (
                        `phone` IS NOT NULL
                        AND CHAR_LENGTH(TRIM(`phone`)) > 0
                    )
                )
            ");
        } elseif ($driver === 'sqlite') {
            DB::unprepared("
                CREATE TRIGGER users_contact_method_insert
                BEFORE INSERT ON users
                FOR EACH ROW
                WHEN (
                    (NEW.email IS NULL OR LENGTH(TRIM(NEW.email)) = 0)
                    AND
                    (NEW.phone IS NULL OR LENGTH(TRIM(NEW.phone)) = 0)
                )
                BEGIN
                    SELECT RAISE(
                        ABORT,
                        'users must have email or phone'
                    );
                END;
            ");

            DB::unprepared("
                CREATE TRIGGER users_contact_method_update
                BEFORE UPDATE OF email, phone ON users
                FOR EACH ROW
                WHEN (
                    (NEW.email IS NULL OR LENGTH(TRIM(NEW.email)) = 0)
                    AND
                    (NEW.phone IS NULL OR LENGTH(TRIM(NEW.phone)) = 0)
                )
                BEGIN
                    SELECT RAISE(
                        ABORT,
                        'users must have email or phone'
                    );
                END;
            ");
        } else {
            throw new RuntimeException(
                'Unsupported database driver: '.$driver
            );
        }
    }

    public function down(): void
    {
        $hasPhoneOnlyUsers = DB::table('users')
            ->whereNull('email')
            ->exists();

        if ($hasPhoneOnlyUsers) {
            throw new RuntimeException(
                'Rollback aborted: phone-only users exist.'
            );
        }

        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement("
                ALTER TABLE `users`
                DROP CHECK `users_contact_method_check`
            ");
        } elseif ($driver === 'sqlite') {
            DB::unprepared(
                'DROP TRIGGER IF EXISTS users_contact_method_insert'
            );

            DB::unprepared(
                'DROP TRIGGER IF EXISTS users_contact_method_update'
            );
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_phone_unique');

            $table->dropColumn([
                'phone',
                'phone_verified_at',
            ]);

            $table->string('email')->nullable(false)->change();
        });
    }
};
