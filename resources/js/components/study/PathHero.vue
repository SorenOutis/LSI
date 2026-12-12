<template>
    <section class="surface-card overflow-hidden">
        <div class="grid lg:grid-cols-2">
            <div class="p-6 sm:p-8">
                <slot name="left" />
            </div>
            <div class="relative overflow-hidden bg-brand-soft p-6 sm:p-8">
                <slot name="right" />
            </div>
        </div>
    </section>
</template>
