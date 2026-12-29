<template>
    <section
        class="surface-card overflow-hidden rounded-[24px] border border-border/80 bg-card dark:border-white/[0.08] dark:bg-[#111113]"
    >
        <div class="grid lg:grid-cols-2">
            <div class="p-6 sm:p-8">
                <slot name="left" />
            </div>
            <div
                class="relative overflow-hidden border-t border-border/60 bg-brand-soft p-6 sm:p-8 lg:border-t-0 lg:border-l dark:border-white/[0.06] dark:bg-white/[0.025]"
            >
                <slot name="right" />
            </div>
        </div>
    </section>
</template>
