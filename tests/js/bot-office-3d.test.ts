import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { mountBotOffice3D as MountBotOffice3D } from '@/filament/bot-office-3d';

// The renderer needs a real WebGL context, which jsdom has no way to provide.
// Only WebGLRenderer is stubbed: every other three.js export stays real so the
// scene graph, sprites and materials behave exactly as they do in the browser.
vi.mock('three', async (importOriginal) => {
    // A plain cast keeps the mock honest without an `import()` type annotation.
    const actual = (await importOriginal()) as Record<string, unknown>;

    class FakeWebGLRenderer {
        public readonly domElement = document.createElement('canvas');
        public readonly shadowMap: Record<string, unknown> = {};
        public readonly render = vi.fn();
        public readonly setSize = vi.fn();
        public readonly setPixelRatio = vi.fn();
        public readonly dispose = vi.fn();

        public constructor() {
            const renderers = ((
                globalThis as Record<string, unknown>
            ).__fakeRenderers ??= []) as unknown[];
            renderers.push(this);
        }
    }

    return {
        ...actual,
        WebGLRenderer:
            FakeWebGLRenderer as unknown as typeof actual.WebGLRenderer,
    };
});

interface FakeIntersectionObserver {
    callback: IntersectionObserverCallback;
    observed: Element[];
    disconnect: () => void;
    observe: (el: Element) => void;
    unobserve: () => void;
    takeRecords: () => [];
}

const observers: FakeIntersectionObserver[] = [];

if (typeof globalThis.requestAnimationFrame !== 'function') {
    globalThis.requestAnimationFrame = ((cb: FrameRequestCallback) =>
        setTimeout(
            () => cb(performance.now()),
            16,
        ) as unknown as number) as typeof requestAnimationFrame;
    globalThis.cancelAnimationFrame = ((id: number) =>
        clearTimeout(id)) as typeof cancelAnimationFrame;
}

let mountBotOffice3D: typeof MountBotOffice3D;

const bot = (overrides: Record<string, unknown> = {}) => ({
    id: 1,
    name: 'Registrar',
    title: 'Keeps records',
    initials: 'RG',
    avatar_url: null,
    is_coordinator: false,
    is_active: true,
    op_state: 'sleeping',
    op_label: 'Asleep',
    op_detail: '',
    ...overrides,
});

const makeStage = (): HTMLElement => {
    const container = document.createElement('div');
    container.innerHTML =
        '<div data-office-canvas></div><div data-office-bubbles></div>';
    document.body.appendChild(container);

    return container;
};

const lastRenderer = () =>
    ((globalThis as Record<string, unknown>).__fakeRenderers as any[]).at(-1);

const settle = async (ms = 60) => {
    await new Promise((resolve) => setTimeout(resolve, ms));
};

beforeEach(async () => {
    observers.length = 0;
    (
        (globalThis as Record<string, unknown>).__fakeRenderers as
            | unknown[]
            | undefined
    )?.splice(0);

    (globalThis as Record<string, unknown>).IntersectionObserver = class {
        public readonly observed: Element[] = [];
        public constructor(public callback: IntersectionObserverCallback) {
            observers.push(this as unknown as FakeIntersectionObserver);
        }
        public observe(el: Element) {
            this.observed.push(el);
        }
        public unobserve() {}
        public disconnect() {}
        public takeRecords() {
            return [];
        }
    };

    vi.stubGlobal(
        'ResizeObserver',
        class {
            public observe() {}
            public unobserve() {}
            public disconnect() {}
        },
    );

    // jsdom has no canvas backend and logs a "not implemented" warning for every
    // 2D context request. The scene only needs the calls to be no-ops.
    vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue(null);

    ({ mountBotOffice3D } = await import('@/filament/bot-office-3d'));
});

afterEach(() => {
    document.body.innerHTML = '';
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
    delete (globalThis as Record<string, unknown>).IntersectionObserver;
});

describe('bot office 3D floor', () => {
    it('mounts a canvas into the stage and exposes the global', () => {
        const stage = makeStage();
        const controller = mountBotOffice3D(stage, {
            bots: [bot()],
            recent_chitchat: [],
        });

        expect(stage.querySelector('canvas')).not.toBeNull();
        expect(window.BotOffice3D?.mount).toBeTypeOf('function');

        controller.destroy();
        expect(stage.querySelector('canvas')).toBeNull();
    });

    it('shows a work bubble for a working bot and clears it when it sleeps', () => {
        const stage = makeStage();
        const bubbles = stage.querySelector(
            '[data-office-bubbles]',
        ) as HTMLElement;
        const controller = mountBotOffice3D(stage, {
            bots: [bot({ op_state: 'working', op_label: 'Grading' })],
            recent_chitchat: [],
        });

        expect(bubbles.children).toHaveLength(1);

        controller.update({
            bots: [bot({ op_state: 'sleeping' })],
            recent_chitchat: [],
        });

        expect(bubbles.children).toHaveLength(0);
        controller.destroy();
    });

    it('stops rendering while the stage is scrolled out of view', async () => {
        const stage = makeStage();
        const controller = mountBotOffice3D(stage, {
            bots: [bot()],
            recent_chitchat: [],
        });
        const renderer = lastRenderer();

        await settle();
        expect(renderer.render).toHaveBeenCalled();

        observers[0].callback(
            [{ isIntersecting: false } as IntersectionObserverEntry],
            observers[0] as never,
        );
        await settle();
        const pausedAt = renderer.render.mock.calls.length;

        await settle(80);
        expect(
            renderer.render.mock.calls.length - pausedAt,
        ).toBeLessThanOrEqual(1);

        observers[0].callback(
            [{ isIntersecting: true } as IntersectionObserverEntry],
            observers[0] as never,
        );
        await settle(80);
        expect(renderer.render.mock.calls.length).toBeGreaterThan(pausedAt + 1);

        controller.destroy();
    });

    it('reports a lost WebGL context instead of leaving a dead canvas', () => {
        const stage = makeStage();
        const onContextLost = vi.fn();
        const controller = mountBotOffice3D(
            stage,
            { bots: [bot()], recent_chitchat: [] },
            { onContextLost },
        );
        const canvas = stage.querySelector('canvas') as HTMLCanvasElement;
        const event = new Event('webglcontextlost', { cancelable: true });

        canvas.dispatchEvent(event);

        expect(event.defaultPrevented).toBe(true);
        expect(onContextLost).toHaveBeenCalledTimes(1);

        controller.destroy();
    });

    it('restores the camera from the last visit and writes it back', () => {
        const saved = { position: [-3, 13.5, 9], target: [-3, 0.5, -4.5] };
        localStorage.setItem('bot_operations_camera', JSON.stringify(saved));

        const stage = makeStage();
        const controller = mountBotOffice3D(stage, {
            bots: [bot()],
            recent_chitchat: [],
        });

        controller.destroy();

        const persisted = JSON.parse(
            localStorage.getItem('bot_operations_camera') || '{}',
        );
        const round = (values: number[]) =>
            values.map((value) => Number(value.toFixed(3)));

        expect(round(persisted.position)).toEqual(saved.position);
        expect(round(persisted.target)).toEqual(saved.target);
        localStorage.removeItem('bot_operations_camera');
    });

    it('steps through bots with the arrow keys and announces them', () => {
        const stage = makeStage();
        const controller = mountBotOffice3D(stage, {
            bots: [
                bot({ id: 1, name: 'Registrar' }),
                bot({ id: 2, name: 'Data Steward' }),
            ],
            recent_chitchat: [],
        });
        const canvas = stage.querySelector('canvas') as HTMLCanvasElement;
        const live = stage.querySelector('[aria-live]') as HTMLElement;

        canvas.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }),
        );
        expect(live.textContent).toContain('Registrar');

        canvas.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }),
        );
        expect(live.textContent).toContain('Data Steward');

        canvas.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }),
        );
        expect(live.textContent).toBe('');

        controller.destroy();
    });

    it('keeps a resized stage in sync after the view is toggled back', () => {
        const stage = makeStage();
        const controller = mountBotOffice3D(stage, {
            bots: [bot()],
            recent_chitchat: [],
        });
        const renderer = lastRenderer();

        controller.resize();

        expect(renderer.setSize).toHaveBeenCalled();
        expect(renderer.setSize.mock.calls.at(-1)).toEqual([320, 360]);
        controller.destroy();
    });
});
