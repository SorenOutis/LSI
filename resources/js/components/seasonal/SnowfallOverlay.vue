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
    rotation: number;
    spin: number;
    crystal: boolean;
}

const canvasRef = ref<HTMLCanvasElement | null>(null);
let rafId: number | null = null;
let resizeObserver: ResizeObserver | null = null;
let flakes: Flake[] = [];
let width = 0;
let height = 0;

const getFlakeCount = (): number => {
    const isNarrow = typeof window !== 'undefined' && window.innerWidth < 768;
    const isLowEnd =
        typeof document !== 'undefined' &&
        document.documentElement.hasAttribute('data-low-end');
    return isNarrow || isLowEnd ? 14 : 26;
};

const createFlake = (randomY = false): Flake => {
    const crystal = Math.random() < 0.65;
    return {
        x: Math.random() * (width || 1200),
        y: randomY ? Math.random() * (height || 800) : -14,
        radius: crystal ? 2.6 + Math.random() * 2.4 : 1.2 + Math.random() * 1.4,
        speedY: 0.45 + Math.random() * 0.85,
        speedX: (Math.random() - 0.5) * 0.3,
        opacity: 0.16 + Math.random() * 0.18,
        phase: Math.random() * Math.PI * 2,
        rotation: Math.random() * Math.PI * 2,
        spin: (Math.random() - 0.5) * 0.015,
        crystal,
    };
};

const drawCrystal = (
    ctx: CanvasRenderingContext2D,
    x: number,
    y: number,
    r: number,
    rotation: number,
    color: string,
): void => {
    ctx.save();
    ctx.translate(x, y);
    ctx.rotate(rotation);
    ctx.strokeStyle = color;
    ctx.lineWidth = Math.max(0.6, r * 0.12);
    ctx.lineCap = 'round';

    const armStep = Math.PI / 3;
    const branchAt = r * 0.55;
    const branchLen = r * 0.32;

    ctx.beginPath();
    for (let i = 0; i < 6; i++) {
        const angle = i * armStep;
        const cos = Math.cos(angle);
        const sin = Math.sin(angle);

        // Main arm
        ctx.moveTo(0, 0);
        ctx.lineTo(cos * r, sin * r);

        // Side chevrons on each arm
        const bx = cos * branchAt;
        const by = sin * branchAt;
        const leftAngle = angle - Math.PI / 4;
        const rightAngle = angle + Math.PI / 4;

        ctx.moveTo(bx, by);
        ctx.lineTo(
            bx + Math.cos(leftAngle) * branchLen,
            by + Math.sin(leftAngle) * branchLen,
        );

        ctx.moveTo(bx, by);
        ctx.lineTo(
            bx + Math.cos(rightAngle) * branchLen,
            by + Math.sin(rightAngle) * branchLen,
        );
    }
    ctx.stroke();
    ctx.restore();
};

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
    const baseRgb = isDark ? '248, 250, 252' : '116, 172, 226';
    const dotRgb = isDark ? '248, 250, 252' : '186, 222, 252';
    const dotStrokeRgb = '96, 148, 204';

    for (let i = 0; i < flakes.length; i++) {
        const flake = flakes[i];
        flake.phase += 0.015;
        flake.y += flake.speedY;
        flake.x += flake.speedX + Math.sin(flake.phase) * 0.25;
        flake.rotation += flake.spin;

        if (flake.y > height + 16) {
            flakes[i] = createFlake(false);
            continue;
        }
        if (flake.x > width + 16) {
            flake.x = -16;
        } else if (flake.x < -16) {
            flake.x = width + 16;
        }

        if (flake.crystal) {
            drawCrystal(
                ctx,
                flake.x,
                flake.y,
                flake.radius,
                flake.rotation,
                `rgba(${baseRgb}, ${flake.opacity})`,
            );
        } else {
            ctx.beginPath();
            ctx.arc(flake.x, flake.y, flake.radius, 0, Math.PI * 2);
            ctx.fillStyle = `rgba(${dotRgb}, ${flake.opacity})`;
            ctx.fill();

            if (!isDark) {
                ctx.strokeStyle = `rgba(${dotStrokeRgb}, ${Math.min(1, flake.opacity * 0.7)})`;
                ctx.lineWidth = 0.85;
                ctx.stroke();
            }
        }
    }

    rafId = window.requestAnimationFrame(tick);
};

onMounted(() => {
    resize();
    flakes = Array.from({ length: getFlakeCount() }, () => createFlake(true));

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
