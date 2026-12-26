<?php

use App\Support\PaymentPricing;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('workspace_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('course_certificate_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 40)->index();
            $table->string('status', 24)->default('paid')->index();
            $table->unsignedBigInteger('amount_centavos');
            $table->string('currency', 8)->default('PHP');
            $table->string('provider', 64)->default('Stripe');
            $table->string('reference', 120)->unique();
            $table->string('description')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('paid_at')->index();
            $table->timestamps();
        });

        $this->backfillExistingPayments();
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_transactions');
    }

    private function backfillExistingPayments(): void
    {
        $now = now();
        $defaultCourseAccessCentavos = PaymentPricing::courseAccessAmountCentavos();

        if (Schema::hasColumn('users', 'has_paid_course_access')) {
            DB::table('users')
                ->where('has_paid_course_access', true)
                ->orderBy('id')
                ->chunkById(100, function ($users) use ($now, $defaultCourseAccessCentavos): void {
                    foreach ($users as $user) {
                        $reference = filled($user->course_access_payment_reference ?? null)
                            ? mb_substr((string) $user->course_access_payment_reference, 0, 120)
                            : 'LEGACY-USER-'.$user->id;

                        $provider = (str_starts_with($reference, 'pi_') || str_starts_with($reference, 'cs_'))
                            ? 'Stripe'
                            : 'Demo Checkout';

                        DB::table('payment_transactions')->insertOrIgnore([
                            'user_id' => $user->id,
                            'workspace_id' => $user->current_workspace_id ?? null,
                            'course_id' => null,
                            'course_certificate_id' => null,
                            'type' => 'course_access',
                            'status' => 'paid',
                            'amount_centavos' => $defaultCourseAccessCentavos,
                            'currency' => 'PHP',
                            'provider' => $provider,
                            'reference' => $reference,
                            'description' => 'LSI Pro · Lifetime Access',
                            'meta' => json_encode(['backfilled' => true]),
                            'paid_at' => $user->course_access_paid_at ?? $now,
                            'created_at' => $user->course_access_paid_at ?? $now,
                            'updated_at' => $now,
                        ]);
                    }
                });
        }

        if (Schema::hasTable('course_certificates') && Schema::hasColumn('course_certificates', 'paid_at')) {
            $defaultCertCentavos = PaymentPricing::DEFAULT_CERTIFICATE_RELEASE_PRICE_PHP * 100;

            DB::table('course_certificates')
                ->whereNotNull('paid_at')
                ->orderBy('id')
                ->chunkById(100, function ($certificates) use ($now, $defaultCertCentavos): void {
                    foreach ($certificates as $certificate) {
                        $reference = filled($certificate->payment_reference ?? null)
                            ? mb_substr((string) $certificate->payment_reference, 0, 120)
                            : 'LEGACY-CERT-'.$certificate->id;

                        $provider = (str_starts_with($reference, 'pi_') || str_starts_with($reference, 'cs_'))
                            ? 'Stripe'
                            : 'Demo Checkout';

                        $amount = $certificate->payment_amount_centavos !== null
                            ? (int) $certificate->payment_amount_centavos
                            : $defaultCertCentavos;

                        DB::table('payment_transactions')->insertOrIgnore([
                            'user_id' => $certificate->user_id,
                            'workspace_id' => $certificate->workspace_id ?? null,
                            'course_id' => $certificate->course_id ?? null,
                            'course_certificate_id' => $certificate->id,
                            'type' => 'certificate_release',
                            'status' => 'paid',
                            'amount_centavos' => max(0, $amount),
                            'currency' => 'PHP',
                            'provider' => $provider,
                            'reference' => $reference,
                            'description' => 'Verified Certificate Release',
                            'meta' => json_encode(['backfilled' => true]),
                            'paid_at' => $certificate->paid_at,
                            'created_at' => $certificate->paid_at,
                            'updated_at' => $now,
                        ]);
                    }
                });
        }
    }
};
