<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';

interface Flake {
    x: number;
    y: number;
    radius: number;
    speedY: number;
    speedX: number;
    opacity: number;
    phase: number;
}

const canvasRef = ref<HTMLCanvasElement | null>(null);
let rafId: number | null = null;
let resizeObserver: ResizeObserver | null = null;
let flakes: Flake[] = [];
let width = 0;
let height = 0;

const FLAKE_COUNT = 42;

const createFlake = (randomY = false): Flake => ({
    x: Math.random() * (width || 1200),
    y: randomY ? Math.random() * (height || 800) : -10,
    radius: 1.8 + Math.random() * 2.6,
    speedY: 0.45 + Math.random() * 0.85,
    speedX: (Math.random() - 0.5) * 0.3,
    opacity: 0.55 + Math.random() * 0.4,
    phase: Math.random() * Math.PI * 2,
});

const resize = (): void => {
    const canvas = canvasRef.value;
    if (!canvas) {
        return;
    }

    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    width = window.innerWidth;
    height = window.innerHeight;
    canvas.width = Math.floor(width * dpr);
    canvas.height = Math.floor(height * dpr);
    canvas.style.width = `${width}px`;
    canvas.style.height = `${height}px`;

    const ctx = canvas.getContext('2d');
    if (ctx) {
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    }
};

const tick = (): void => {
    if (document.hidden) {
        rafId = window.requestAnimationFrame(tick);
        return;
    }

    const canvas = canvasRef.value;
    const ctx = canvas?.getContext('2d');
    if (!canvas || !ctx) {
        return;
    }

    ctx.clearRect(0, 0, width, height);

    const isDark = document.documentElement.classList.contains('dark');
    const baseRgb = isDark ? '248, 250, 252' : '186, 222, 252';
    const strokeRgb = isDark ? '226, 232, 240' : '96, 148, 204';

    for (let i = 0; i < flakes.length; i++) {
        const flake = flakes[i];
        flake.phase += 0.015;
        flake.y += flake.speedY;
        flake.x += flake.speedX + Math.sin(flake.phase) * 0.25;

        if (flake.y > height + 10) {
            flakes[i] = createFlake(false);
            continue;
        }
        if (flake.x > width + 10) {
            flake.x = -10;
        } else if (flake.x < -10) {
            flake.x = width + 10;
        }

        ctx.beginPath();
        ctx.arc(flake.x, flake.y, flake.radius, 0, Math.PI * 2);
        ctx.fillStyle = `rgba(${baseRgb}, ${flake.opacity})`;
        ctx.fill();

        if (!isDark) {
            ctx.strokeStyle = `rgba(${strokeRgb}, ${Math.min(1, flake.opacity * 0.7)})`;
            ctx.lineWidth = 0.85;
            ctx.stroke();
        }
    }

    rafId = window.requestAnimationFrame(tick);
};

onMounted(() => {
    resize();
    flakes = Array.from({ length: FLAKE_COUNT }, () => createFlake(true));

    if (typeof ResizeObserver !== 'undefined') {
        resizeObserver = new ResizeObserver(resize);
        resizeObserver.observe(document.documentElement);
    }
    window.addEventListener('resize', resize, { passive: true });
    rafId = window.requestAnimationFrame(tick);
});

onBeforeUnmount(() => {
    if (rafId !== null) {
        window.cancelAnimationFrame(rafId);
        rafId = null;
    }
    resizeObserver?.disconnect();
    window.removeEventListener('resize', resize);
});
</script>

<template>
    <canvas
        ref="canvasRef"
        aria-hidden="true"
        class="pointer-events-none fixed inset-0 z-40"
    />
</template>
