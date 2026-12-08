<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table): void {
            $table->string('certificate_signature_image')->nullable()->after('certificate_template_image');
            $table->string('certificate_signatory_name', 160)->nullable()->after('certificate_signature_image');
            $table->string('certificate_signatory_title', 160)->nullable()->after('certificate_signatory_name');
        });

        Schema::table('course_certificates', function (Blueprint $table): void {
            $table->string('verification_code', 32)->nullable()->unique()->after('certificate_code');
        });

        // Backfill verification_code for any existing certificates.
        $existingIds = DB::table('course_certificates')
            ->whereNull('verification_code')
            ->pluck('id');

        foreach ($existingIds as $id) {
            do {
                $code = $this->generateMixedVerificationCode();
            } while (DB::table('course_certificates')->where('verification_code', $code)->exists());

            DB::table('course_certificates')
                ->where('id', $id)
                ->update(['verification_code' => $code]);
        }
    }

    public function down(): void
    {
        Schema::table('course_certificates', function (Blueprint $table): void {
            $table->dropUnique(['verification_code']);
            $table->dropColumn('verification_code');
        });

        Schema::table('courses', function (Blueprint $table): void {
            $table->dropColumn([
                'certificate_signature_image',
                'certificate_signatory_name',
                'certificate_signatory_title',
            ]);
        });
    }

    private function generateMixedVerificationCode(): string
    {
        $letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $digits = '23456789';
        $all = $letters.$digits;
        $chars = [];

        for ($i = 0; $i < 3; $i++) {
            $chars[] = $letters[random_int(0, strlen($letters) - 1)];
        }

        for ($i = 0; $i < 3; $i++) {
            $chars[] = $digits[random_int(0, strlen($digits) - 1)];
        }

        for ($i = 0; $i < 2; $i++) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }

        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return 'VRF-'.implode('', $chars);
    }
};
