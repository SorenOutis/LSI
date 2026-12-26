<x-filament-widgets::widget>
    <div
        class="rounded-3xl border border-stone-200/80 bg-white/95 p-5 shadow-sm backdrop-blur-sm dark:border-white/10 dark:bg-[#141414] sm:p-6"
        data-testid="workspace-pricing-widget"
    >
        {{-- Top header: Workspace title, live seats badge, segmented billing toggle --}}
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center rounded-full bg-amber-500/12 px-2.5 py-0.5 text-[11px] font-semibold tracking-wide text-amber-700 uppercase dark:bg-amber-400/15 dark:text-amber-300">
                        Workspace Pricing
                    </span>
                    <span class="inline-flex items-center gap-1 rounded-full border border-stone-200 bg-stone-50 px-2.5 py-0.5 text-xs font-medium text-stone-700 tabular-nums dark:border-white/10 dark:bg-white/5 dark:text-stone-300">
                        <x-heroicon-m-users class="h-3.5 w-3.5" />
                        {{ $seatCount }} {{ \Illuminate\Support\Str::plural('active seat', $seatCount) }}
                    </span>
                    @if ($planStatus === 'active')
                        <span class="inline-flex items-center gap-1 rounded-full bg-emerald-500/12 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 dark:bg-emerald-400/15 dark:text-emerald-300">
                            <x-heroicon-m-check-circle class="h-3.5 w-3.5" />
                            Active &middot; {{ $paidSeats }} paid &middot; Renews {{ $planExpiresAtLabel }}
                        </span>
                    @elseif ($planStatus === 'expiring_soon')
                        <span class="inline-flex items-center gap-1 rounded-full bg-amber-500/15 px-2.5 py-0.5 text-xs font-semibold text-amber-700 dark:bg-amber-400/20 dark:text-amber-300">
                            <x-heroicon-m-clock class="h-3.5 w-3.5" />
                            Expiring {{ $planExpiresAtLabel }}
                        </span>
                    @elseif ($planStatus === 'expired')
                        <span class="inline-flex items-center gap-1 rounded-full bg-rose-500/15 px-2.5 py-0.5 text-xs font-semibold text-rose-700 dark:bg-rose-400/20 dark:text-rose-300">
                            Plan Expired ({{ $planExpiresAtLabel }})
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1 rounded-full border border-stone-200 bg-stone-50 px-2.5 py-0.5 text-xs font-medium text-stone-500 dark:border-white/10 dark:bg-white/5 dark:text-stone-400">
                            No Active Plan
                        </span>
                    @endif
                </div>
                <h2 class="text-lg font-semibold tracking-tight text-stone-950 dark:text-white sm:text-xl">
                    {{ $workspaceName }} &middot; Seat Plan
                </h2>
                <p class="text-xs text-stone-500 dark:text-stone-400 sm:text-sm">
                    Live per-seat rates synced automatically from platform pricing.
                </p>
            </div>

            {{-- Apple-style segmented control --}}
            <div
                class="inline-flex w-full items-center rounded-2xl border border-stone-200/80 bg-stone-100/90 p-1 sm:w-auto dark:border-white/10 dark:bg-white/5"
                role="group"
                aria-label="Billing cycle"
            >
                <button
                    type="button"
                    wire:click="setBillingCycle('monthly')"
                    class="flex-1 cursor-pointer rounded-xl px-3.5 py-2 text-xs font-semibold transition sm:flex-none {{ $billingCycle === 'monthly' ? 'bg-white text-stone-950 shadow-sm dark:bg-stone-800 dark:text-white' : 'text-stone-500 hover:text-stone-900 dark:text-stone-400 dark:hover:text-white' }}"
                >
                    Monthly
                </button>
                <button
                    type="button"
                    wire:click="setBillingCycle('semester')"
                    class="inline-flex flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-xl px-3.5 py-2 text-xs font-semibold transition sm:flex-none {{ $billingCycle === 'semester' ? 'bg-white text-stone-950 shadow-sm dark:bg-stone-800 dark:text-white' : 'text-stone-500 hover:text-stone-900 dark:text-stone-400 dark:hover:text-white' }}"
                >
                    <span>Per Semester</span>
                    @if ($savingsPercent > 0)
                        <span class="rounded-full bg-emerald-500/15 px-1.5 py-0.5 text-[10px] font-bold text-emerald-700 tabular-nums dark:bg-emerald-400/20 dark:text-emerald-300">
                            Save {{ $savingsPercent }}%
                        </span>
                    @endif
                </button>
            </div>
        </div>

        {{-- Main pricing breakdown row --}}
        <div class="mt-5 grid gap-4 lg:grid-cols-12">
            <div class="flex flex-col justify-between gap-4 rounded-2xl border border-stone-200/80 bg-stone-50/70 p-4 sm:flex-row sm:items-center sm:p-5 lg:col-span-7 dark:border-white/10 dark:bg-white/[0.03]">
                <div>
                    <p class="text-xs font-medium text-stone-500 dark:text-stone-400">
                        {{ $billingCycle === 'semester' ? 'Semester rate per seat' : 'Monthly rate per seat' }}
                    </p>
                    <div class="mt-1 flex flex-wrap items-baseline gap-1.5">
                        <span class="text-3xl font-bold tracking-tight text-stone-950 tabular-nums dark:text-white">
                            {{ $activeUnitPriceLabel }}
                        </span>
                        <span class="text-xs font-medium text-stone-500 dark:text-stone-400">
                            {{ $activeUnitSuffix }}
                        </span>
                    </div>
                    <p class="mt-1.5 text-xs text-stone-500 tabular-nums dark:text-stone-400">
                        Monthly: {{ $monthlyPriceLabel }}/seat ({{ $monthlyTotalLabel }} total)
                        &middot;
                        Semester: {{ $semesterPriceLabel }}/seat ({{ $semesterTotalLabel }} total)
                    </p>
                </div>

                <div class="flex flex-col items-start gap-2 sm:items-end">
                    <div class="sm:text-right">
                        <p class="text-[11px] font-medium tracking-wide text-stone-500 uppercase dark:text-stone-400">
                            Estimated Total
                        </p>
                        <p class="text-2xl font-bold tracking-tight text-stone-950 tabular-nums dark:text-white">
                            {{ $activeTotalLabel }}
                        </p>
                    </div>
                    @if ($stripeConfigured)
                        <button
                            type="button"
                            wire:click="startStripeCheckout"
                            wire:loading.attr="disabled"
                            data-testid="workspace-stripe-checkout-btn"
                            class="inline-flex min-h-10 cursor-pointer items-center justify-center gap-2 rounded-full bg-stone-950 px-5 text-xs font-semibold text-white shadow-sm transition hover:opacity-90 focus-visible:ring-2 focus-visible:ring-amber-500/40 focus-visible:outline-none disabled:opacity-60 dark:bg-white dark:text-stone-950"
                        >
                            <x-heroicon-m-credit-card class="h-4 w-4" />
                            <span>Pay {{ $activeTotalLabel }} via Stripe</span>
                        </button>
                    @else
                        <button
                            type="button"
                            wire:click="openCheckoutModal"
                            class="inline-flex min-h-10 cursor-pointer items-center justify-center gap-2 rounded-full bg-stone-950 px-5 text-xs font-semibold text-white shadow-sm transition hover:opacity-90 focus-visible:ring-2 focus-visible:ring-amber-500/40 focus-visible:outline-none dark:bg-white dark:text-stone-950"
                        >
                            <x-heroicon-m-credit-card class="h-4 w-4" />
                            <span>Pay / Activate Plan</span>
                        </button>
                    @endif
                </div>
            </div>

            {{-- Dynamic student platform pricing summary --}}
            <div class="flex flex-col justify-between gap-3 rounded-2xl border border-stone-200/80 bg-white p-4 sm:p-5 lg:col-span-5 dark:border-white/10 dark:bg-white/[0.02]">
                <p class="text-[11px] font-semibold tracking-wider text-stone-500 uppercase dark:text-stone-400">
                    Live Student Rates
                </p>
                <div class="divide-y divide-stone-200/70 text-xs dark:divide-white/10">
                    <div class="flex items-center justify-between gap-3 py-2">
                        <span class="text-stone-600 dark:text-stone-300">Student Lifetime Pro</span>
                        <span class="font-semibold text-stone-950 tabular-nums dark:text-white">
                            {{ $courseAccessPriceLabel }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between gap-3 py-2">
                        <span class="text-stone-600 dark:text-stone-300">Certificate Release</span>
                        @if ($sectionCertificatePaymentRequired)
                            <span class="font-semibold text-stone-950 tabular-nums dark:text-white">
                                {{ $certificateReleasePriceLabel }}
                            </span>
                        @else
                            <span class="inline-flex items-center rounded-full bg-emerald-500/12 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:bg-emerald-400/15 dark:text-emerald-300">
                                Free
                            </span>
                        @endif
                    </div>
                </div>
                <p class="text-[11px] text-stone-400 dark:text-stone-500">
                    Managed centrally by Super Admin in Platform Settings.
                </p>
            </div>
        </div>
    </div>

    {{-- Checkout Modal --}}
    @if ($showCheckoutModal)
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/45 p-4 backdrop-blur-md"
            role="dialog"
            aria-modal="true"
            aria-labelledby="ws-checkout-title"
        >
            <div class="relative w-full max-w-md overflow-hidden rounded-[28px] border border-stone-200/80 bg-white p-6 text-stone-950 shadow-2xl dark:border-white/10 dark:bg-[#171717] dark:text-white sm:p-7">
                <button
                    type="button"
                    wire:click="closeCheckoutModal"
                    aria-label="Close checkout"
                    class="absolute top-4 right-4 inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-full text-stone-500 transition hover:bg-stone-100 hover:text-stone-900 dark:text-stone-400 dark:hover:bg-white/10 dark:hover:text-white"
                >
                    <x-heroicon-m-x-mark class="h-5 w-5" />
                </button>

                <div class="space-y-1">
                    <span class="inline-flex items-center rounded-full bg-amber-500/12 px-2.5 py-0.5 text-[10px] font-bold tracking-[0.12em] text-amber-700 uppercase dark:bg-amber-400/15 dark:text-amber-300">
                        Workspace Billing
                    </span>
                    <h3 id="ws-checkout-title" class="text-xl font-bold tracking-tight">
                        Confirm Seat Plan
                    </h3>
                    <p class="text-xs text-stone-500 dark:text-stone-400">
                        {{ $workspaceName }} &middot; {{ $seatCount }} {{ \Illuminate\Support\Str::plural('seat', $seatCount) }} ({{ $billingCycle === 'semester' ? 'Per Semester' : 'Monthly' }})
                    </p>
                </div>

                <div class="mt-5 rounded-2xl border border-stone-200/80 bg-stone-50/80 p-4 dark:border-white/10 dark:bg-white/[0.04]">
                    <div class="flex items-center justify-between text-xs text-stone-600 dark:text-stone-300">
                        <span>{{ $seatCount }} × {{ $activeUnitPriceLabel }} {{ $activeUnitSuffix }}</span>
                        <span class="text-base font-bold text-stone-950 tabular-nums dark:text-white">{{ $activeTotalLabel }}</span>
                    </div>
                </div>

                <div class="mt-5 space-y-2">
                    <p class="text-xs font-semibold text-stone-700 dark:text-stone-300">Payment Method</p>
                    <div class="grid grid-cols-3 gap-2">
                        @foreach (['gcash' => 'GCash', 'maya' => 'Maya', 'card' => 'Card'] as $methodKey => $methodName)
                            <button
                                type="button"
                                wire:click="$set('paymentMethod', '{{ $methodKey }}')"
                                class="min-h-11 cursor-pointer rounded-2xl border text-xs font-semibold transition {{ $paymentMethod === $methodKey ? 'border-stone-950 bg-stone-950 text-white dark:border-white dark:bg-white dark:text-stone-950' : 'border-stone-200 bg-white text-stone-700 hover:border-stone-400 dark:border-white/10 dark:bg-white/5 dark:text-stone-300' }}"
                            >
                                {{ $methodName }}
                            </button>
                        @endforeach
                    </div>
                </div>

                <div class="mt-6 flex flex-col gap-2">
                    <button
                        type="button"
                        wire:click="confirmSeatPayment"
                        class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center rounded-2xl bg-amber-600 px-4 text-sm font-semibold text-white transition hover:bg-amber-500"
                    >
                        Confirm Payment &middot; {{ $activeTotalLabel }}
                    </button>
                    <button
                        type="button"
                        wire:click="closeCheckoutModal"
                        class="inline-flex min-h-10 w-full cursor-pointer items-center justify-center rounded-2xl text-xs font-medium text-stone-500 transition hover:bg-stone-100 hover:text-stone-900 dark:text-stone-400 dark:hover:bg-white/5 dark:hover:text-white"
                    >
                        Cancel
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- Apple HIG Payment Confirmation Sheet --}}
    @if ($paymentConfirmation)
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/45 p-4 backdrop-blur-md"
            role="dialog"
            aria-modal="true"
            aria-labelledby="ws-confirmation-title"
            data-testid="workspace-payment-confirmation"
        >
            <div class="relative w-full max-w-md overflow-hidden rounded-[28px] border border-stone-200/70 bg-white p-6 text-stone-950 shadow-[0_24px_64px_-16px_rgb(0_0_0/0.32)] dark:border-white/10 dark:bg-[#171717] dark:text-white sm:p-7">
                <button
                    type="button"
                    wire:click="dismissPaymentConfirmation"
                    aria-label="Close confirmation"
                    class="absolute top-4 right-4 inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-full text-stone-500 transition hover:bg-stone-100 hover:text-stone-900 dark:text-stone-400 dark:hover:bg-white/10 dark:hover:text-white"
                >
                    <x-heroicon-m-x-mark class="h-5 w-5" />
                </button>

                <div class="pt-2 text-center">
                    <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-emerald-500/12 text-emerald-600 ring-8 ring-emerald-500/6 dark:text-emerald-400">
                        <x-heroicon-m-check class="h-7 w-7" />
                    </span>

                    <div class="mt-4 flex justify-center">
                        <span class="inline-flex items-center gap-1 rounded-full border border-amber-500/30 bg-amber-500/10 px-2.5 py-0.5 text-[10px] font-bold tracking-[0.12em] text-amber-700 uppercase dark:text-amber-300">
                            {{ $paymentConfirmation['badgeLabel'] }}
                        </span>
                    </div>

                    <h3 id="ws-confirmation-title" class="mt-2.5 text-xl font-bold tracking-tight">
                        {{ $paymentConfirmation['title'] }}
                    </h3>
                    <p class="mx-auto mt-1.5 max-w-[34ch] text-xs leading-relaxed text-stone-500 dark:text-stone-400 sm:text-sm">
                        Your {{ $paymentConfirmation['cycleLabel'] }} seat plan receipt for {{ $paymentConfirmation['workspaceName'] }} is ready.
                    </p>
                </div>

                <dl class="mt-6 divide-y divide-stone-200/70 rounded-2xl border border-stone-200/70 bg-stone-50/75 text-xs dark:divide-white/10 dark:border-white/10 dark:bg-white/[0.03] sm:text-[13px]">
                    <div class="flex items-center justify-between gap-4 px-4 py-3">
                        <dt class="text-stone-500 dark:text-stone-400">Workspace</dt>
                        <dd class="font-semibold text-stone-950 dark:text-white">{{ $paymentConfirmation['workspaceName'] }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-4 px-4 py-3">
                        <dt class="text-stone-500 dark:text-stone-400">Plan</dt>
                        <dd class="font-medium text-stone-950 dark:text-white">{{ $paymentConfirmation['planLabel'] }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-4 px-4 py-3">
                        <dt class="text-stone-500 dark:text-stone-400">Seats</dt>
                        <dd class="font-medium text-stone-950 tabular-nums dark:text-white">{{ $paymentConfirmation['seatsLabel'] }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-4 px-4 py-3">
                        <dt class="text-stone-500 dark:text-stone-400">Amount Paid</dt>
                        <dd class="font-semibold text-stone-950 tabular-nums dark:text-white">{{ $paymentConfirmation['amountLabel'] }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-4 px-4 py-3">
                        <dt class="text-stone-500 dark:text-stone-400">Method</dt>
                        <dd class="font-medium text-stone-950 dark:text-white">{{ $paymentConfirmation['provider'] }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-4 px-4 py-3">
                        <dt class="text-stone-500 dark:text-stone-400">Status</dt>
                        <dd>
                            <span class="inline-flex items-center gap-1 rounded-full bg-emerald-500/12 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700 dark:text-emerald-300">
                                <x-heroicon-m-check class="h-3 w-3" />
                                Paid
                            </span>
                        </dd>
                    </div>
                    @if (! empty($paymentConfirmation['invoiceNumber']))
                        <div class="flex items-center justify-between gap-4 px-4 py-3">
                            <dt class="text-stone-500 dark:text-stone-400">Invoice</dt>
                            <dd class="font-mono text-[11px] font-medium text-stone-950 dark:text-white sm:text-xs">
                                {{ $paymentConfirmation['invoiceNumber'] }}
                            </dd>
                        </div>
                    @endif
                    <div class="flex items-center justify-between gap-4 px-4 py-3">
                        <dt class="text-stone-500 dark:text-stone-400">Reference</dt>
                        <dd class="max-w-[13rem] truncate font-mono text-[11px] font-medium text-stone-950 dark:text-white sm:text-xs" title="{{ $paymentConfirmation['reference'] }}">
                            {{ $paymentConfirmation['reference'] }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-4 px-4 py-3">
                        <dt class="text-stone-500 dark:text-stone-400">Date</dt>
                        <dd class="font-medium text-stone-950 tabular-nums dark:text-white">{{ $paymentConfirmation['paidAt'] }}</dd>
                    </div>
                </dl>

                <button
                    type="button"
                    wire:click="dismissPaymentConfirmation"
                    class="mt-6 inline-flex min-h-11 w-full cursor-pointer items-center justify-center rounded-2xl bg-stone-950 px-4 text-sm font-semibold text-white transition hover:opacity-90 dark:bg-white dark:text-stone-950"
                >
                    Done
                </button>

                <p class="mt-3 flex items-center justify-center gap-1.5 text-[11px] text-stone-500 dark:text-stone-400">
                    <x-heroicon-m-shield-check class="h-3.5 w-3.5 text-emerald-600 dark:text-emerald-400" />
                    Receipt sent to your email &middot; Instant confirmation
                </p>
            </div>
        </div>
    @endif
</x-filament-widgets::widget>
