<x-filament-panels::page>
    <x-filament::section
        heading="Effective configuration"
        description="The environment switch and publisher ID live in config; the ad-eligible allowlist is code-defined and read-only here. Ads only load when the environment switch, publisher ID, and ads.txt record all agree."
    >
        <dl class="grid gap-x-8 gap-y-6 sm:grid-cols-2">
            @foreach ($this->statusRows() as $row)
                <div @class(['space-y-1', 'sm:col-span-2' => $row['full'] ?? false])>
                    <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">
                        {{ $row['label'] }}
                    </dt>
                    <dd class="flex flex-wrap items-center gap-2 text-sm text-gray-950 dark:text-white">
                        <span class="font-medium">{{ $row['value'] }}</span>
                        <x-filament::badge :color="$row['color']" size="sm">
                            {{ $row['badge'] }}
                        </x-filament::badge>
                    </dd>
                </div>
            @endforeach
        </dl>

        <p class="mt-6 text-xs leading-relaxed text-gray-500 dark:text-gray-400">
            The publisher ID, slot, and allowlist are environment or code controlled.
            <a
                href="{{ asset('ads.txt') }}"
                target="_blank"
                rel="noopener noreferrer"
                class="font-medium text-primary-600 underline underline-offset-2 hover:text-primary-500 dark:text-primary-400"
            >
                View the live ads.txt record
            </a>.
        </p>
    </x-filament::section>

    <form wire:submit="save">
        {{ $this->form }}

        <div class="mt-6">
            <x-filament::button type="submit">
                Save Settings
            </x-filament::button>
        </div>
    </form>

    <x-filament::section
        heading="Google policy work"
        description="These are dashboard-side tasks recorded above so the safety gate and the AdSense account stay aligned."
    >
        <ul class="list-disc space-y-2 ps-5 text-sm leading-relaxed text-gray-600 dark:text-gray-300">
            <li>Use a Google-certified CMP for EEA, UK, and Switzerland traffic; do not fall back to the old cookie notice there.</li>
            <li>Verify that AdSense teen treatment (TFAT) matches the signed-in student audience, and re-check it after policy changes.</li>
            <li>Confirm the site is verified in AdSense and that the Policy Center has no unresolved issues before increasing traffic.</li>
            <li>The AdSense dashboard exclusions are only a second copy of the server gate; they do not replace it.</li>
        </ul>

        <p class="mt-4 text-xs leading-relaxed text-gray-500 dark:text-gray-400">
            <a
                href="https://adsense.google.com/"
                target="_blank"
                rel="noopener noreferrer"
                class="font-medium text-primary-600 underline underline-offset-2 hover:text-primary-500 dark:text-primary-400"
            >
                Open AdSense
            </a>
            to review the Policy Center, CMP, and teen treatment settings.
        </p>
    </x-filament::section>

    @if ($checkOutput !== '')
        <x-filament::section
            heading="Configuration check output"
            description="Output from the last php artisan adsense:check run on this page. It is generated from the saved configuration."
        >
            <pre class="overflow-x-auto rounded-lg bg-gray-50 p-4 font-mono text-xs leading-relaxed text-gray-950 dark:bg-white/5 dark:text-white">{{ $checkOutput }}</pre>
        </x-filament::section>
    @endif
</x-filament-panels::page>
