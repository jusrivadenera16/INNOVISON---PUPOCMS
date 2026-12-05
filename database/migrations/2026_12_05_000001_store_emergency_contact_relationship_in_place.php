<?php

use App\Services\HealthDataEncrypter;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
        'health_profile_emp',
        'health_profiles',
        'dependents_profiles',
    ];

    private const FIELD = 'emergency_contact_relationship';
    private const MIRROR = 'emergency_contact_relationship_encrypted';

    public function up(): void
    {
        foreach (self::TABLES as $tableName) {
            if (!Schema::hasTable($tableName)
                || !Schema::hasColumn($tableName, self::FIELD)
                || !Schema::hasColumn($tableName, self::MIRROR)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table): void {
                $table->text(self::FIELD)->nullable()->change();
            });

            $encrypter = app(HealthDataEncrypter::class);

            DB::table($tableName)
                ->select(['id', self::FIELD, self::MIRROR])
                ->orderBy('id')
                ->chunkById(200, function ($rows) use ($tableName, $encrypter): void {
                    foreach ($rows as $row) {
                        $mirrorValue = $row->{self::MIRROR};
                        $fieldValue = $row->{self::FIELD};

                        if (is_string($mirrorValue) && $mirrorValue !== '') {
                            // The mirror already contains ciphertext. Copy it
                            // byte-for-byte so no decrypt/re-encrypt is needed.
                            $valueToStore = $mirrorValue;
                        } elseif (is_string($fieldValue) && $fieldValue !== '') {
                            // Preserve any pre-mirror value safely. This also
                            // makes the migration idempotent if interrupted.
                            $valueToStore = $this->isEncrypted($encrypter, $fieldValue)
                                ? $fieldValue
                                : $encrypter->encrypt($fieldValue);
                        } else {
                            $valueToStore = null;
                        }

                        DB::table($tableName)
                            ->where('id', $row->id)
                            ->update([self::FIELD => $valueToStore]);
                    }
                });

            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn(self::MIRROR);
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $tableName) {
            if (!Schema::hasTable($tableName)
                || !Schema::hasColumn($tableName, self::FIELD)
                || Schema::hasColumn($tableName, self::MIRROR)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table): void {
                $table->text(self::MIRROR)->nullable()->after(self::FIELD);
            });

            DB::table($tableName)
                ->select(['id', self::FIELD])
                ->whereNotNull(self::FIELD)
                ->orderBy('id')
                ->chunkById(200, function ($rows) use ($tableName): void {
                    foreach ($rows as $row) {
                        DB::table($tableName)
                            ->where('id', $row->id)
                            ->update([
                                self::MIRROR => $row->{self::FIELD},
                                self::FIELD => null,
                            ]);
                    }
                });

            Schema::table($tableName, function (Blueprint $table): void {
                $table->string(self::FIELD, 120)->nullable()->change();
            });
        }
    }

    private function isEncrypted(HealthDataEncrypter $encrypter, string $value): bool
    {
        try {
            $encrypter->decrypt($value);

            return true;
        } catch (DecryptException) {
            return false;
        }
    }
};
