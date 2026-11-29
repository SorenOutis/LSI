import * as THREE from 'three';
import { OrbitControls } from 'three/examples/jsm/controls/OrbitControls.js';
import { planAssignments } from './office-assignments';
import { PLANT_POSITIONS, buildOfficeNavGrid, findPath } from './office-nav';

export interface OfficeBotState {
    id: number;
    name: string;
    title: string | null;
    initials: string;
    avatar_url: string | null;
    is_coordinator: boolean;
    is_active: boolean;
    op_state: 'working' | 'queued' | 'sleeping' | 'error' | 'paused' | string;
    op_label: string;
    op_detail: string;
}

export interface OfficeChitchatMessage {
    id: number;
    bot_id: number | null;
    bot_name: string;
    body: string;
    posted_at_iso: string | null;
    posted_at_label: string | null;
}

export interface OfficeState {
    bots: OfficeBotState[];
    recent_chitchat: OfficeChitchatMessage[];
}

export interface OfficeCallbacks {
    onSelectBot?: (botId: number) => void;
    /** The WebGL context was lost; the host should rebuild the scene. */
    onContextLost?: () => void;
}

export type CameraPreset =
    | 'overview'
    | 'offices'
    | 'commons'
    | 'recreation'
    | 'reset';

export interface OfficeController {
    update: (state: OfficeState) => void;
    setCameraPreset: (preset: CameraPreset) => void;
    resize: () => void;
    destroy: () => void;
}

type IdleActivity = 'desk' | 'coffee' | 'gaming' | 'nap' | 'socialize';

interface AmenitySpot {
    id: string;
    activity: IdleActivity;
    pos: THREE.Vector3;
    lookAt: THREE.Vector3;
    occupiedBy: number | null;
    /** Height the bot sits above the floor when using this spot (e.g. on a daybed). */
    lift?: number;
}

interface OfficeSlot {
    index: number;
    center: THREE.Vector3;
    seatPos: THREE.Vector3;
    lookAt: THREE.Vector3;
    group: THREE.Group;
    signSprite: THREE.Sprite | null;
    signMat: THREE.SpriteMaterial | null;
    screenMat: THREE.MeshStandardMaterial;
}

interface BotActor {
    id: number;
    data: OfficeBotState;
    officeIndex: number;
    outfitColor: number;
    group: THREE.Group;
    bodyMesh: THREE.Mesh;
    headMesh: THREE.Mesh;
    armL: THREE.Mesh;
    armR: THREE.Mesh;
    ringMesh: THREE.Mesh;
    haloMesh: THREE.Mesh | null;
    beaconMesh: THREE.Mesh;
    nameSprite: THREE.Sprite;
    nameMat: THREE.SpriteMaterial;
    /** GPU resources owned by this actor alone, freed when it leaves. */
    own: Array<{ dispose: () => void }>;
    pos: THREE.Vector3;
    target: THREE.Vector3;
    lookAt: THREE.Vector3;
    activity: IdleActivity;
    seatLift: number;
    labelKey: string;
    decisionTimer: number;
    spotId: string | null;
    phaseOffset: number;
    chatTarget: THREE.Vector3 | null;
    chatLookAt: THREE.Vector3 | null;
    chatUntil: number;
    isSprinting: boolean;
    path: THREE.Vector3[];
}

interface SpeechBubble {
    messageId: number;
    botId: number;
    botName: string;
    body: string;
    kind: 'dialogue' | 'working' | 'queued';
    expiresAt: number;
    element: HTMLDivElement;
}

const STATE_COLORS: Record<string, number> = {
    working: 0x10b981,
    queued: 0xf59e0b,
    sleeping: 0x3b82f6,
    error: 0xf43f5e,
    paused: 0x64748b,
};

// Distinct outfit colors so every role looks unique
const BOT_OUTFIT_PALETTE: number[] = [
    0x0ea5e9, // Sky blue
    0xf43f5e, // Coral rose
    0xd97706, // Royal amber (Coordinator)
    0x10b981, // Emerald
    0x8b5cf6, // Violet
    0xec4899, // Magenta
    0x14b8a6, // Teal
    0xea580c, // Terracotta
    0x6366f1, // Indigo
    0x84cc16, // Olive lime
];

const ACTIVITY_BADGE: Record<IdleActivity, string> = {
    desk: 'At desk',
    coffee: 'Coffee break',
    gaming: 'Gaming',
    nap: 'Recharging',
    socialize: 'Briefing hub',
};

// ------------------------------------------------------------------
// Procedural Realistic Textures
// ------------------------------------------------------------------
function makeWoodFloorTexture(isDark: boolean): THREE.CanvasTexture {
    const canvas = document.createElement('canvas');
    canvas.width = 512;
    canvas.height = 512;
    const ctx = canvas.getContext('2d');
    if (ctx) {
        ctx.fillStyle = isDark ? '#27201a' : '#d6b892';
        ctx.fillRect(0, 0, 512, 512);

        const plankH = 64;
        const shades = isDark
            ? ['#2b231c', '#241d17', '#302720', '#272019']
            : ['#d8bc97', '#cfb088', '#dfc5a2', '#c8a77e'];

        for (let row = 0; row < 8; row++) {
            const y = row * plankH;
            const offset = (row % 2) * 128;
            for (let col = -1; col < 3; col++) {
                const x = col * 256 + offset;
                ctx.fillStyle = shades[(row + col + 4) % shades.length];
                ctx.fillRect(x, y, 254, plankH - 2);

                // Subtle wood grain lines
                ctx.strokeStyle = isDark
                    ? 'rgba(0,0,0,0.18)'
                    : 'rgba(120,80,40,0.12)';
                ctx.lineWidth = 1;
                for (let g = 10; g < plankH - 6; g += 14) {
                    ctx.beginPath();
                    ctx.moveTo(x + 4, y + g);
                    ctx.lineTo(x + 248, y + g + ((row % 3) - 1) * 2);
                    ctx.stroke();
                }
            }
            ctx.fillStyle = isDark ? 'rgba(0,0,0,0.4)' : 'rgba(110,75,40,0.22)';
            ctx.fillRect(0, y + plankH - 2, 512, 2);
        }
    }
    const tex = new THREE.CanvasTexture(canvas);
    tex.wrapS = THREE.RepeatWrapping;
    tex.wrapT = THREE.RepeatWrapping;
    tex.repeat.set(6, 5);
    tex.colorSpace = THREE.SRGBColorSpace;
    return tex;
}

function makeTileFloorTexture(isDark: boolean): THREE.CanvasTexture {
    const canvas = document.createElement('canvas');
    canvas.width = 256;
    canvas.height = 256;
    const ctx = canvas.getContext('2d');
    if (ctx) {
        ctx.fillStyle = isDark ? '#1e242b' : '#e5e7eb';
        ctx.fillRect(0, 0, 256, 256);
        const size = 64;
        for (let y = 0; y < 256; y += size) {
            for (let x = 0; x < 256; x += size) {
                const alt = ((x + y) / size) % 2 === 0;
                ctx.fillStyle = isDark
                    ? alt
                        ? '#232a32'
                        : '#1b2028'
                    : alt
                      ? '#f3f4f6'
                      : '#e2e8f0';
                ctx.fillRect(x + 2, y + 2, size - 4, size - 4);
            }
        }
    }
    const tex = new THREE.CanvasTexture(canvas);
    tex.wrapS = THREE.RepeatWrapping;
    tex.wrapT = THREE.RepeatWrapping;
    tex.repeat.set(3, 2);
    tex.colorSpace = THREE.SRGBColorSpace;
    return tex;
}

function makeRugTexture(
    baseHex: string,
    accentHex: string,
): THREE.CanvasTexture {
    const canvas = document.createElement('canvas');
    canvas.width = 256;
    canvas.height = 256;
    const ctx = canvas.getContext('2d');
    if (ctx) {
        ctx.fillStyle = baseHex;
        ctx.fillRect(0, 0, 256, 256);
        ctx.strokeStyle = accentHex;
        ctx.lineWidth = 8;
        ctx.strokeRect(14, 14, 228, 228);
        ctx.lineWidth = 2;
        ctx.strokeRect(26, 26, 204, 204);
    }
    const tex = new THREE.CanvasTexture(canvas);
    tex.colorSpace = THREE.SRGBColorSpace;
    return tex;
}

function makeWindowTexture(isDark: boolean): THREE.CanvasTexture {
    const canvas = document.createElement('canvas');
    canvas.width = 512;
    canvas.height = 192;
    const ctx = canvas.getContext('2d');
    if (ctx) {
        const grad = ctx.createLinearGradient(0, 0, 0, 192);
        if (isDark) {
            grad.addColorStop(0, '#0f172a');
            grad.addColorStop(0.65, '#1e293b');
            grad.addColorStop(1, '#312e81');
        } else {
            grad.addColorStop(0, '#7dd3fc');
            grad.addColorStop(0.7, '#bae6fd');
            grad.addColorStop(1, '#e0f2fe');
        }
        ctx.fillStyle = grad;
        ctx.fillRect(0, 0, 512, 192);

        // Distant city skyline silhouettes
        ctx.fillStyle = isDark ? '#0b1120' : '#94a3b8';
        [20, 70, 130, 190, 250, 320, 390, 450].forEach((bx, i) => {
            const h = 35 + ((i * 29) % 55);
            ctx.fillRect(bx, 192 - h, 42, h);
        });

        // Window frame mullions
        ctx.strokeStyle = isDark ? '#334155' : '#cbd5e1';
        ctx.lineWidth = 10;
        ctx.strokeRect(0, 0, 512, 192);
        ctx.lineWidth = 6;
        for (const x of [128, 256, 384]) {
            ctx.beginPath();
            ctx.moveTo(x, 0);
            ctx.lineTo(x, 192);
            ctx.stroke();
        }
    }
    const tex = new THREE.CanvasTexture(canvas);
    tex.colorSpace = THREE.SRGBColorSpace;
    return tex;
}

function makeMonitorScreenTexture(accentHex: string): THREE.CanvasTexture {
    const canvas = document.createElement('canvas');
    canvas.width = 256;
    canvas.height = 144;
    const ctx = canvas.getContext('2d');
    if (ctx) {
        ctx.fillStyle = '#0f172a';
        ctx.fillRect(0, 0, 256, 144);
        // Sidebar
        ctx.fillStyle = '#1e293b';
        ctx.fillRect(0, 0, 48, 144);
        // Top header bar
        ctx.fillStyle = '#1e293b';
        ctx.fillRect(54, 8, 194, 18);
        ctx.fillStyle = accentHex;
        ctx.fillRect(60, 13, 52, 8);
        // Metric cards
        ctx.fillStyle = '#1e293b';
        ctx.fillRect(54, 34, 60, 32);
        ctx.fillRect(121, 34, 60, 32);
        ctx.fillRect(188, 34, 60, 32);
        // Chart bars
        ctx.fillStyle = '#1e293b';
        ctx.fillRect(54, 74, 194, 60);
        const heights = [22, 36, 28, 44, 38, 48, 32];
        heights.forEach((h, i) => {
            ctx.fillStyle = i % 2 === 0 ? accentHex : '#38bdf8';
            ctx.fillRect(68 + i * 24, 126 - h, 14, h);
        });
    }
    const tex = new THREE.CanvasTexture(canvas);
    tex.colorSpace = THREE.SRGBColorSpace;
    return tex;
}

function makeMenuBoardTexture(): THREE.CanvasTexture {
    const canvas = document.createElement('canvas');
    canvas.width = 384;
    canvas.height = 192;
    const ctx = canvas.getContext('2d');
    if (ctx) {
        ctx.fillStyle = '#18181b';
        ctx.fillRect(0, 0, 384, 192);
        ctx.strokeStyle = '#92400e';
        ctx.lineWidth = 10;
        ctx.strokeRect(5, 5, 374, 182);

        ctx.fillStyle = '#fbbf24';
        ctx.font = 'bold 24px system-ui, sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText('☕  CAFE & PANTRY', 192, 42);

        ctx.fillStyle = '#e4e4e7';
        ctx.font = '500 18px system-ui, sans-serif';
        ctx.textAlign = 'left';
        ctx.fillText('• Espresso / Americano', 36, 82);
        ctx.fillText('• Oat Milk Latte', 36, 112);
        ctx.fillText('• Iced Matcha', 36, 142);
        ctx.fillText('• Cold Brew', 226, 82);
        ctx.fillText('• Croissant', 226, 112);
        ctx.fillText('• Green Tea', 226, 142);
    }
    const tex = new THREE.CanvasTexture(canvas);
    tex.colorSpace = THREE.SRGBColorSpace;
    return tex;
}

function makeWhiteboardTexture(): THREE.CanvasTexture {
    const canvas = document.createElement('canvas');
    canvas.width = 384;
    canvas.height = 192;
    const ctx = canvas.getContext('2d');
    if (ctx) {
        ctx.fillStyle = '#f8fafc';
        ctx.fillRect(0, 0, 384, 192);
        ctx.strokeStyle = '#64748b';
        ctx.lineWidth = 8;
        ctx.strokeRect(4, 4, 376, 184);

        ctx.fillStyle = '#0f172a';
        ctx.font = 'bold 18px system-ui, sans-serif';
        ctx.fillText('DAILY OPERATIONS & HANDOFFS', 22, 32);

        // Sticky notes
        const notes: Array<[number, number, string]> = [
            [24, 52, '#fef08a'],
            [92, 52, '#bae6fd'],
            [160, 52, '#bbf7d0'],
            [24, 114, '#fecdd3'],
        ];
        for (const [nx, ny, col] of notes) {
            ctx.fillStyle = col;
            ctx.fillRect(nx, ny, 56, 48);
            ctx.fillStyle = 'rgba(0,0,0,0.25)';
            ctx.fillRect(nx + 6, ny + 12, 42, 4);
            ctx.fillRect(nx + 6, ny + 22, 32, 4);
        }

        // Flowchart boxes on right
        ctx.strokeStyle = '#0ea5e9';
        ctx.lineWidth = 3;
        ctx.strokeRect(245, 58, 110, 34);
        ctx.strokeStyle = '#10b981';
        ctx.strokeRect(245, 118, 110, 34);
        ctx.beginPath();
        ctx.moveTo(300, 92);
        ctx.lineTo(300, 118);
        ctx.stroke();
    }
    const tex = new THREE.CanvasTexture(canvas);
    tex.colorSpace = THREE.SRGBColorSpace;
    return tex;
}

function makeArcadeScreenTexture(): THREE.CanvasTexture {
    const canvas = document.createElement('canvas');
    canvas.width = 128;
    canvas.height = 192;
    const ctx = canvas.getContext('2d');
    if (ctx) {
        ctx.fillStyle = '#09090b';
        ctx.fillRect(0, 0, 128, 192);
        // Marquee
        ctx.fillStyle = '#ec4899';
        ctx.fillRect(8, 8, 112, 34);
        ctx.fillStyle = '#ffffff';
        ctx.font = 'bold 16px monospace';
        ctx.textAlign = 'center';
        ctx.fillText('ARCADE', 64, 30);
        // Pac-maze style lines
        ctx.strokeStyle = '#3b82f6';
        ctx.lineWidth = 3;
        ctx.strokeRect(14, 56, 100, 116);
        ctx.fillStyle = '#facc15';
        ctx.beginPath();
        ctx.arc(64, 114, 12, 0.25 * Math.PI, 1.75 * Math.PI);
        ctx.lineTo(64, 114);
        ctx.fill();
    }
    const tex = new THREE.CanvasTexture(canvas);
    tex.colorSpace = THREE.SRGBColorSpace;
    return tex;
}

function createLiveGameScreen(): {
    texture: THREE.CanvasTexture;
    tick: (elapsed: number) => void;
} {
    const canvas = document.createElement('canvas');
    canvas.width = 320;
    canvas.height = 160;
    const ctx = canvas.getContext('2d');
    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;

    let lastDraw = -1;
    const tick = (elapsed: number) => {
        if (!ctx || elapsed - lastDraw < 0.14) return;
        lastDraw = elapsed;

        // Space/arcade background
        ctx.fillStyle = '#09051a';
        ctx.fillRect(0, 0, 320, 160);

        // Starfield
        ctx.fillStyle = 'rgba(255,255,255,0.6)';
        for (let i = 0; i < 18; i++) {
            const sx = (i * 53 + elapsed * 18) % 320;
            const sy = (i * 37) % 140;
            ctx.fillRect(sx, sy, 2, 2);
        }

        // Top HUD
        ctx.fillStyle = '#e879f9';
        ctx.font = 'bold 13px monospace';
        ctx.fillText(
            `SCORE ${String(Math.floor(elapsed * 25) % 9999).padStart(4, '0')}`,
            12,
            20,
        );
        ctx.fillStyle = '#38bdf8';
        ctx.fillText('P1 vs P2', 238, 20);

        // Enemy formation
        for (let i = 0; i < 5; i++) {
            const ex = 50 + i * 52 + Math.sin(elapsed * 2 + i) * 14;
            const ey = 46 + Math.cos(elapsed * 2.5 + i) * 6;
            ctx.fillStyle = i % 2 === 0 ? '#f43f5e' : '#a855f7';
            ctx.fillRect(ex - 10, ey - 6, 20, 12);
        }

        // Player ships & laser
        const p1x = 110 + Math.sin(elapsed * 1.9) * 55;
        const p2x = 210 + Math.cos(elapsed * 1.6) * 55;
        ctx.fillStyle = '#22d3ee';
        ctx.beginPath();
        ctx.moveTo(p1x, 126);
        ctx.lineTo(p1x - 10, 144);
        ctx.lineTo(p1x + 10, 144);
        ctx.fill();

        ctx.fillStyle = '#34d399';
        ctx.beginPath();
        ctx.moveTo(p2x, 126);
        ctx.lineTo(p2x - 10, 144);
        ctx.lineTo(p2x + 10, 144);
        ctx.fill();

        const laserY = 120 - ((elapsed * 140) % 90);
        ctx.fillStyle = '#fde047';
        ctx.fillRect(p1x - 2, laserY, 4, 12);
        ctx.fillRect(p2x - 2, (laserY + 35) % 120, 4, 12);

        texture.needsUpdate = true;
    };

    tick(0);
    return { texture, tick };
}

function makeZoneSignTexture(
    title: string,
    subtitle: string,
    accentHex: string,
    isDark: boolean,
): THREE.CanvasTexture {
    const canvas = document.createElement('canvas');
    canvas.width = 480;
    canvas.height = 112;
    const ctx = canvas.getContext('2d');
    if (ctx) {
        ctx.fillStyle = isDark
            ? 'rgba(15, 23, 42, 0.88)'
            : 'rgba(255, 255, 255, 0.94)';
        ctx.strokeStyle = accentHex;
        ctx.lineWidth = 4;
        ctx.beginPath();
        ctx.roundRect(8, 8, 464, 96, 20);
        ctx.fill();
        ctx.stroke();

        ctx.fillStyle = accentHex;
        ctx.beginPath();
        ctx.arc(38, 56, 10, 0, Math.PI * 2);
        ctx.fill();

        ctx.fillStyle = isDark ? '#f8fafc' : '#0f172a';
        ctx.font = 'bold 28px system-ui, -apple-system, sans-serif';
        ctx.fillText(title, 62, 50);

        ctx.fillStyle = isDark ? '#94a3b8' : '#475569';
        ctx.font = '500 20px system-ui, -apple-system, sans-serif';
        ctx.fillText(subtitle, 62, 82);
    }
    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;
    return texture;
}

const NAMEPLATE_WIDTH = 380;
const NAMEPLATE_HEIGHT = 116;

/**
 * Splits text at word boundaries into at most `maxLines` lines, ellipsising
 * whatever does not fit. Long single words are cut rather than overflowing.
 */
export function wrapCanvasText(
    ctx: CanvasRenderingContext2D,
    text: string,
    maxWidth: number,
    maxLines: number,
): string[] {
    const words = text.split(/\s+/).filter(Boolean);
    const lines: string[] = [];
    let current = '';

    for (let index = 0; index < words.length; index++) {
        const word = words[index];
        const candidate = current === '' ? word : `${current} ${word}`;

        if (ctx.measureText(candidate).width <= maxWidth || current === '') {
            current = candidate;
            continue;
        }

        lines.push(current);

        // The rest of the text becomes the final line, so it is truncated with
        // an ellipsis instead of silently disappearing.
        if (lines.length === maxLines - 1) {
            current = words.slice(index).join(' ');
            break;
        }

        current = word;
    }

    if (current !== '' && lines.length < maxLines) {
        lines.push(current);
    }

    const last = lines.length - 1;
    let line = lines[last] ?? '';

    if (line !== '' && ctx.measureText(line).width > maxWidth) {
        while (
            line.length > 1 &&
            ctx.measureText(`${line}…`).width > maxWidth
        ) {
            line = line.slice(0, -1).trimEnd();
        }

        lines[last] = `${line}…`;
    }

    return lines;
}

function makeNameplateTexture(
    name: string,
    tag: string,
    outfitHex: string,
    isCoordinator: boolean,
    isDark: boolean,
): THREE.CanvasTexture {
    const canvas = document.createElement('canvas');
    canvas.width = NAMEPLATE_WIDTH;
    canvas.height = NAMEPLATE_HEIGHT;
    const ctx = canvas.getContext('2d');
    if (ctx) {
        ctx.fillStyle = isDark
            ? 'rgba(9, 9, 11, 0.88)'
            : 'rgba(255, 255, 255, 0.95)';
        ctx.strokeStyle = isCoordinator ? '#f59e0b' : outfitHex;
        ctx.lineWidth = isCoordinator ? 4 : 3;
        ctx.beginPath();
        ctx.roundRect(8, 8, NAMEPLATE_WIDTH - 16, NAMEPLATE_HEIGHT - 16, 22);
        ctx.fill();
        ctx.stroke();

        ctx.fillStyle = isDark ? '#f8fafc' : '#09090b';
        ctx.font = '600 24px system-ui, -apple-system, sans-serif';
        ctx.textAlign = 'center';
        const titleText = isCoordinator ? `★ ${name}` : name;
        const lines = wrapCanvasText(ctx, titleText, NAMEPLATE_WIDTH - 60, 2);
        const nameTop = lines.length > 1 ? 42 : 52;

        lines.forEach((line, index) => {
            ctx.fillText(line, NAMEPLATE_WIDTH / 2, nameTop + index * 27);
        });

        ctx.fillStyle = isDark ? '#94a3b8' : '#475569';
        ctx.font = '500 18px system-ui, -apple-system, sans-serif';
        ctx.fillText(
            tag,
            NAMEPLATE_WIDTH / 2,
            nameTop + (lines.length - 1) * 27 + 30,
        );
    }
    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;
    return texture;
}

function makeOfficeSignTexture(
    roleName: string,
    isCoordinator: boolean,
    isDark: boolean,
): THREE.CanvasTexture {
    const canvas = document.createElement('canvas');
    canvas.width = 320;
    canvas.height = 72;
    const ctx = canvas.getContext('2d');
    if (ctx) {
        ctx.fillStyle = isDark
            ? 'rgba(15, 23, 42, 0.92)'
            : 'rgba(248, 250, 252, 0.96)';
        ctx.strokeStyle = isCoordinator ? '#f59e0b' : '#64748b';
        ctx.lineWidth = 3;
        ctx.beginPath();
        ctx.roundRect(4, 4, 312, 64, 14);
        ctx.fill();
        ctx.stroke();

        ctx.fillStyle = isDark ? '#f1f5f9' : '#0f172a';
        ctx.font = '600 19px system-ui, -apple-system, sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        let clipped = roleName;

        while (clipped.length > 1 && ctx.measureText(clipped).width > 300) {
            clipped = `${clipped.slice(0, -2).trimEnd()}…`;
        }

        ctx.fillText(clipped, 160, 36);
    }
    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;
    return texture;
}

function makeContactShadowTexture(): THREE.CanvasTexture {
    const canvas = document.createElement('canvas');
    canvas.width = 96;
    canvas.height = 96;
    const ctx = canvas.getContext('2d');
    if (ctx) {
        const gradient = ctx.createRadialGradient(48, 48, 2, 48, 48, 46);
        gradient.addColorStop(0, 'rgba(15, 23, 42, 0.55)');
        gradient.addColorStop(0.55, 'rgba(15, 23, 42, 0.22)');
        gradient.addColorStop(1, 'rgba(15, 23, 42, 0)');
        ctx.fillStyle = gradient;
        ctx.fillRect(0, 0, 96, 96);
    }
    return new THREE.CanvasTexture(canvas);
}

export function mountBotOffice3D(
    container: HTMLElement,
    initialState: OfficeState,
    callbacks: OfficeCallbacks = {},
): OfficeController {
    const isDark = document.documentElement.classList.contains('dark');
    const reduceMotion =
        window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches ??
        false;
    const disposables: Array<{ dispose: () => void }> = [];
    // Sprites are world-scaled, so they balloon when you zoom in. Keep a registry
    // and rescale them by camera distance so labels stay readable at any zoom.
    const scaleTracked: Array<{
        obj: THREE.Object3D;
        baseW: number;
        baseH: number;
        owner?: number;
    }> = [];

    const scene = new THREE.Scene();
    scene.background = new THREE.Color(isDark ? 0x0b0f17 : 0xe2e8f0);

    const width = Math.max(container.clientWidth, 320);
    const height = Math.max(container.clientHeight, 360);

    const camera = new THREE.PerspectiveCamera(44, width / height, 0.1, 160);
    camera.position.set(0, 20.5, 23.5);

    // A 2x ratio on a retina phone means four times the fragments for a
    // decorative floor; 1.5 is the point where it still looks sharp.
    const maxPixelRatio = Math.min(window.devicePixelRatio || 1, 1.5);
    const renderer = new THREE.WebGLRenderer({
        antialias: true,
        powerPreference: 'high-performance',
    });
    renderer.setSize(width, height);
    renderer.setPixelRatio(maxPixelRatio);
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = THREE.PCFSoftShadowMap;
    renderer.domElement.style.display = 'block';
    renderer.domElement.style.width = '100%';
    renderer.domElement.style.height = '100%';

    const canvasHost =
        container.querySelector<HTMLElement>('[data-office-canvas]') ??
        container;
    canvasHost.innerHTML = '';
    canvasHost.appendChild(renderer.domElement);

    const bubbleLayer = container.querySelector<HTMLElement>(
        '[data-office-bubbles]',
    );

    const tooltipEl = document.createElement('div');
    tooltipEl.style.cssText = [
        'position:absolute',
        'left:0',
        'top:0',
        'z-index:30',
        'display:none',
        'pointer-events:none',
        'transform:translate(-50%,-100%)',
        'max-width:220px',
        'padding:6px 9px',
        'border-radius:10px',
        'font-size:11px',
        'line-height:1.35',
        'box-shadow:0 6px 18px rgba(0,0,0,0.28)',
        `border:1px solid ${isDark ? 'rgba(255,255,255,0.16)' : 'rgba(15,23,42,0.12)'}`,
        `background:${isDark ? 'rgba(24,24,27,0.96)' : 'rgba(255,255,255,0.97)'}`,
        `color:${isDark ? '#f4f4f5' : '#18181b'}`,
    ].join(';');
    const tooltipTitleEl = document.createElement('div');
    tooltipTitleEl.style.cssText =
        'font-weight:600;font-size:10px;text-transform:uppercase;letter-spacing:0.04em;' +
        `color:${isDark ? '#fbbf24' : '#b45309'};`;
    const tooltipBodyEl = document.createElement('div');
    tooltipBodyEl.style.cssText = 'margin-top:2px;';
    tooltipEl.appendChild(tooltipTitleEl);
    tooltipEl.appendChild(tooltipBodyEl);
    // The bubble layer belongs to speech bubbles only; the hover tooltip is
    // chrome that sits above it.
    container.appendChild(tooltipEl);

    // Screen readers get the same hover information through the keyboard.
    const liveRegion = document.createElement('div');
    liveRegion.setAttribute('aria-live', 'polite');
    liveRegion.style.cssText =
        'position:absolute;width:1px;height:1px;margin:-1px;padding:0;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap;border:0;';
    container.appendChild(liveRegion);

    const controls = new OrbitControls(camera, renderer.domElement);
    controls.enableDamping = true;
    controls.dampingFactor = 0.07;
    controls.maxPolarAngle = Math.PI / 2.15;
    controls.minPolarAngle = Math.PI / 10;
    controls.minDistance = 7;
    controls.maxDistance = 42;
    controls.target.set(0, 0.5, 0);
    controls.update();

    // Warm realistic indoor lighting
    const hemi = new THREE.HemisphereLight(
        0xfffbeb,
        isDark ? 0x1e293b : 0x94a3b8,
        isDark ? 0.85 : 1.05,
    );
    scene.add(hemi);

    const dirLight = new THREE.DirectionalLight(0xfff7ed, isDark ? 1.15 : 1.25);
    dirLight.position.set(14, 24, 16);
    dirLight.castShadow = true;
    dirLight.shadow.mapSize.set(1024, 1024);
    dirLight.shadow.camera.near = 2;
    dirLight.shadow.camera.far = 70;
    dirLight.shadow.camera.left = -20;
    dirLight.shadow.camera.right = 20;
    dirLight.shadow.camera.top = 20;
    dirLight.shadow.camera.bottom = -20;
    scene.add(dirLight);

    // ------------------------------------------------------------------
    // Hardwood Floor & Architectural Walls (No Grid!)
    // ------------------------------------------------------------------
    const woodTex = makeWoodFloorTexture(isDark);
    const floorGeo = new THREE.BoxGeometry(28, 0.4, 22);
    const floorMat = new THREE.MeshStandardMaterial({
        map: woodTex,
        roughness: 0.72,
        metalness: 0.04,
    });
    const floor = new THREE.Mesh(floorGeo, floorMat);
    floor.position.set(0, -0.2, 0);
    floor.receiveShadow = true;
    scene.add(floor);
    disposables.push(woodTex, floorGeo, floorMat);

    const wallMat = new THREE.MeshStandardMaterial({
        color: isDark ? 0x1e2430 : 0xf1f5f9,
        roughness: 0.85,
    });
    const trimMat = new THREE.MeshStandardMaterial({
        color: isDark ? 0x3f2e21 : 0x92400e,
        roughness: 0.6,
    });

    const backWallGeo = new THREE.BoxGeometry(28, 2.8, 0.25);
    const backWall = new THREE.Mesh(backWallGeo, wallMat);
    backWall.position.set(0, 1.4, -10.9);
    backWall.receiveShadow = true;
    scene.add(backWall);

    const leftWallGeo = new THREE.BoxGeometry(0.25, 2.8, 22);
    const leftWall = new THREE.Mesh(leftWallGeo, wallMat);
    leftWall.position.set(-13.9, 1.4, 0);
    leftWall.receiveShadow = true;
    scene.add(leftWall);

    // Baseboards
    const baseBackGeo = new THREE.BoxGeometry(28, 0.22, 0.3);
    const baseBack = new THREE.Mesh(baseBackGeo, trimMat);
    baseBack.position.set(0, 0.11, -10.85);
    scene.add(baseBack);

    const baseLeftGeo = new THREE.BoxGeometry(0.3, 0.22, 22);
    const baseLeft = new THREE.Mesh(baseLeftGeo, trimMat);
    baseLeft.position.set(-13.85, 0.11, 0);
    scene.add(baseLeft);

    // Panoramic windows on back wall
    const winTex = makeWindowTexture(isDark);
    const winGeo = new THREE.PlaneGeometry(7.2, 1.65);
    const winMat = new THREE.MeshBasicMaterial({ map: winTex });
    [-6.8, 6.8].forEach((wx) => {
        const win = new THREE.Mesh(winGeo, winMat);
        win.position.set(wx, 1.65, -10.76);
        scene.add(win);
    });
    disposables.push(
        wallMat,
        trimMat,
        backWallGeo,
        leftWallGeo,
        baseBackGeo,
        baseLeftGeo,
        winTex,
        winGeo,
        winMat,
    );

    // ------------------------------------------------------------------
    // 1. Personal Role Offices Wing (10 furnished suites)
    // ------------------------------------------------------------------
    const officeCoords: Array<[number, number]> = [
        [-9.6, -7.8],
        [-4.8, -7.8],
        [0.0, -7.8], // Coordinator Executive Suite
        [4.8, -7.8],
        [9.6, -7.8],
        [-9.6, -2.2],
        [-4.8, -2.2],
        [-9.6, 3.4],
        [-4.8, 3.4],
        [-9.6, 8.2],
    ];

    const officeSlots: OfficeSlot[] = [];
    const glassMat = new THREE.MeshPhysicalMaterial({
        color: isDark ? 0x93c5fd : 0xe0f2fe,
        transparent: true,
        opacity: 0.2,
        roughness: 0.1,
    });
    const mullionMat = new THREE.MeshStandardMaterial({
        color: isDark ? 0x334155 : 0x475569,
        metalness: 0.4,
    });
    const deskTopMat = new THREE.MeshStandardMaterial({
        color: isDark ? 0x3f2e21 : 0xf8fafc,
        roughness: 0.45,
    });
    const execDeskMat = new THREE.MeshStandardMaterial({
        color: 0x78350f,
        roughness: 0.35,
    });
    const legMat = new THREE.MeshStandardMaterial({
        color: 0x1e293b,
        metalness: 0.45,
    });
    const chairMat = new THREE.MeshStandardMaterial({
        color: isDark ? 0x1e293b : 0x334155,
        roughness: 0.75,
    });
    const monitorFrameMat = new THREE.MeshStandardMaterial({
        color: 0x09090b,
        roughness: 0.4,
    });
    const mugMat = new THREE.MeshStandardMaterial({
        color: 0xf8fafc,
        roughness: 0.3,
    });
    const kbMat = new THREE.MeshStandardMaterial({
        color: 0x18181b,
        roughness: 0.6,
    });

    const rugTexOffice = makeRugTexture(
        isDark ? '#1e293b' : '#cbd5e1',
        '#64748b',
    );
    const rugTexExec = makeRugTexture(
        isDark ? '#422006' : '#fef3c7',
        '#d97706',
    );
    const officeRugGeo = new THREE.BoxGeometry(3.7, 0.025, 3.3);
    const officeRugMat = new THREE.MeshStandardMaterial({
        map: rugTexOffice,
        roughness: 0.95,
    });
    const execRugMat = new THREE.MeshStandardMaterial({
        map: rugTexExec,
        roughness: 0.95,
    });

    const partBackGeo = new THREE.BoxGeometry(4.0, 1.2, 0.06);
    const partSideGeo = new THREE.BoxGeometry(0.06, 1.2, 3.4);
    const postGeo = new THREE.BoxGeometry(0.09, 1.24, 0.09);
    const deskGeo = new THREE.BoxGeometry(1.9, 0.08, 0.88);
    const legGeo = new THREE.BoxGeometry(0.08, 0.65, 0.72);
    const monFrameGeo = new THREE.BoxGeometry(0.84, 0.5, 0.05);
    const monScreenGeo = new THREE.PlaneGeometry(0.78, 0.44);
    const chairSeatGeo = new THREE.BoxGeometry(0.56, 0.1, 0.54);
    const chairBackGeo = new THREE.BoxGeometry(0.54, 0.52, 0.08);
    const kbGeo = new THREE.BoxGeometry(0.46, 0.03, 0.16);
    const mugGeo = new THREE.CylinderGeometry(0.06, 0.05, 0.12, 12);

    const screenTexGreen = makeMonitorScreenTexture('#10b981');
    const screenTexBlue = makeMonitorScreenTexture('#38bdf8');
    const screenTexGold = makeMonitorScreenTexture('#f59e0b');

    disposables.push(
        glassMat,
        mullionMat,
        deskTopMat,
        execDeskMat,
        legMat,
        chairMat,
        monitorFrameMat,
        mugMat,
        kbMat,
        rugTexOffice,
        rugTexExec,
        officeRugGeo,
        officeRugMat,
        execRugMat,
        partBackGeo,
        partSideGeo,
        postGeo,
        deskGeo,
        legGeo,
        monFrameGeo,
        monScreenGeo,
        chairSeatGeo,
        chairBackGeo,
        kbGeo,
        mugGeo,
        screenTexGreen,
        screenTexBlue,
        screenTexGold,
    );

    officeCoords.forEach(([ox, oz], index) => {
        const g = new THREE.Group();
        g.position.set(ox, 0, oz);

        const rug = new THREE.Mesh(
            officeRugGeo,
            index === 2 ? execRugMat : officeRugMat,
        );
        rug.position.y = 0.015;
        rug.receiveShadow = true;
        g.add(rug);

        const pBack = new THREE.Mesh(partBackGeo, glassMat);
        pBack.position.set(0, 0.6, -1.75);
        g.add(pBack);

        const pLeft = new THREE.Mesh(partSideGeo, glassMat);
        pLeft.position.set(-2.0, 0.6, 0);
        g.add(pLeft);

        const pRight = new THREE.Mesh(partSideGeo, glassMat);
        pRight.position.set(2.0, 0.6, 0);
        g.add(pRight);

        [
            [-2.0, -1.75],
            [2.0, -1.75],
            [-2.0, 1.7],
            [2.0, 1.7],
        ].forEach(([px, pz]) => {
            const post = new THREE.Mesh(postGeo, mullionMat);
            post.position.set(px, 0.62, pz);
            g.add(post);
        });

        const top = new THREE.Mesh(
            deskGeo,
            index === 2 ? execDeskMat : deskTopMat,
        );
        top.position.set(0, 0.68, -0.78);
        top.castShadow = true;
        top.receiveShadow = true;
        g.add(top);

        const lL = new THREE.Mesh(legGeo, legMat);
        lL.position.set(-0.82, 0.33, -0.78);
        g.add(lL);

        const lR = new THREE.Mesh(legGeo, legMat);
        lR.position.set(0.82, 0.33, -0.78);
        g.add(lR);

        const monFrame = new THREE.Mesh(monFrameGeo, monitorFrameMat);
        monFrame.position.set(0, 1.0, -0.98);
        monFrame.castShadow = true;
        g.add(monFrame);

        const screenMat = new THREE.MeshStandardMaterial({
            map: index === 2 ? screenTexGold : screenTexBlue,
            emissive: 0xffffff,
            emissiveMap: index === 2 ? screenTexGold : screenTexBlue,
            emissiveIntensity: 0.45,
        });
        const screen = new THREE.Mesh(monScreenGeo, screenMat);
        screen.position.set(0, 1.0, -0.95);
        g.add(screen);

        const kb = new THREE.Mesh(kbGeo, kbMat);
        kb.position.set(0, 0.73, -0.62);
        g.add(kb);

        const mug = new THREE.Mesh(mugGeo, mugMat);
        mug.position.set(0.62, 0.78, -0.66);
        g.add(mug);

        const chairSeat = new THREE.Mesh(chairSeatGeo, chairMat);
        chairSeat.position.set(0, 0.36, 0.05);
        chairSeat.castShadow = true;
        g.add(chairSeat);

        const chairBack = new THREE.Mesh(chairBackGeo, chairMat);
        chairBack.position.set(0, 0.65, 0.28);
        chairBack.castShadow = true;
        g.add(chairBack);

        scene.add(g);
        disposables.push(screenMat);

        officeSlots.push({
            index,
            center: new THREE.Vector3(ox, 0, oz),
            seatPos: new THREE.Vector3(ox, 0, oz + 0.48),
            lookAt: new THREE.Vector3(ox, 0, oz - 1.2),
            group: g,
            signSprite: null,
            signMat: null,
            screenMat,
        });
    });

    // ------------------------------------------------------------------
    // 2. Realistic Amenity Stations (Coffee Bar, Hub, Gaming, Nap Lounge)
    // ------------------------------------------------------------------
    const amenitySpots: AmenitySpot[] = [];

    const addZoneSign = (
        x: number,
        y: number,
        z: number,
        title: string,
        subtitle: string,
        accentHex: string,
    ) => {
        const tex = makeZoneSignTexture(title, subtitle, accentHex, isDark);
        const sMat = new THREE.SpriteMaterial({
            map: tex,
            transparent: true,
            depthWrite: false,
        });
        const sprite = new THREE.Sprite(sMat);
        sprite.position.set(x, y, z);
        sprite.scale.set(3.2, 0.75, 1);
        scene.add(sprite);
        scaleTracked.push({ obj: sprite, baseW: 3.2, baseH: 0.75 });
        disposables.push(tex, sMat);
    };

    // A. Coffee Bar & Pantry (Tiled floor, wood counter, marble top, menu board, espresso)
    const tileTex = makeTileFloorTexture(isDark);
    const cafeFloorGeo = new THREE.BoxGeometry(8.2, 0.03, 5.2);
    const cafeFloorMat = new THREE.MeshStandardMaterial({
        map: tileTex,
        roughness: 0.4,
    });
    const cafeFloor = new THREE.Mesh(cafeFloorGeo, cafeFloorMat);
    cafeFloor.position.set(7.5, 0.015, -1.5);
    cafeFloor.receiveShadow = true;
    scene.add(cafeFloor);

    const barGeo = new THREE.BoxGeometry(4.4, 0.92, 1.0);
    const barMat = new THREE.MeshStandardMaterial({
        color: 0x78350f,
        roughness: 0.55,
    });
    const coffeeBar = new THREE.Mesh(barGeo, barMat);
    coffeeBar.position.set(7.5, 0.46, -2.6);
    coffeeBar.castShadow = true;
    scene.add(coffeeBar);

    const marbleGeo = new THREE.BoxGeometry(4.5, 0.08, 1.1);
    const marbleMat = new THREE.MeshStandardMaterial({
        color: isDark ? 0x334155 : 0xf8fafc,
        roughness: 0.2,
    });
    const marbleTop = new THREE.Mesh(marbleGeo, marbleMat);
    marbleTop.position.set(7.5, 0.95, -2.6);
    scene.add(marbleTop);

    const espressoGeo = new THREE.BoxGeometry(0.75, 0.62, 0.52);
    const espressoMat = new THREE.MeshStandardMaterial({
        color: 0x94a3b8,
        metalness: 0.75,
        roughness: 0.25,
    });
    const espresso = new THREE.Mesh(espressoGeo, espressoMat);
    espresso.position.set(7.5, 1.3, -2.6);
    espresso.castShadow = true;
    scene.add(espresso);

    const menuTex = makeMenuBoardTexture();
    const menuGeo = new THREE.BoxGeometry(2.8, 1.35, 0.08);
    const menuMat = new THREE.MeshStandardMaterial({ map: menuTex });
    const menuBoard = new THREE.Mesh(menuGeo, menuMat);
    menuBoard.position.set(7.5, 1.95, -3.55);
    scene.add(menuBoard);

    const stoolSeatGeo = new THREE.CylinderGeometry(0.26, 0.26, 0.08, 16);
    const stoolLegGeo = new THREE.CylinderGeometry(0.06, 0.14, 0.52, 12);
    const stoolMat = new THREE.MeshStandardMaterial({
        color: 0x92400e,
        roughness: 0.6,
    });
    [-1.35, 0, 1.35].forEach((dx, i) => {
        const seat = new THREE.Mesh(stoolSeatGeo, stoolMat);
        seat.position.set(7.5 + dx, 0.55, -1.45);
        seat.castShadow = true;
        scene.add(seat);
        const sLeg = new THREE.Mesh(stoolLegGeo, legMat);
        sLeg.position.set(7.5 + dx, 0.26, -1.45);
        scene.add(sLeg);
        amenitySpots.push({
            id: `coffee-${i}`,
            activity: 'coffee',
            pos: new THREE.Vector3(7.5 + dx, 0, -0.85),
            lookAt: new THREE.Vector3(7.5 + dx, 0, -2.6),
            occupiedBy: null,
        });
    });
    addZoneSign(
        7.5,
        0.45,
        0.75,
        'Coffee Bar',
        'Espresso & quick breaks',
        '#f59e0b',
    );
    disposables.push(
        tileTex,
        cafeFloorGeo,
        cafeFloorMat,
        barGeo,
        barMat,
        marbleGeo,
        marbleMat,
        espressoGeo,
        espressoMat,
        menuTex,
        menuGeo,
        menuMat,
        stoolSeatGeo,
        stoolLegGeo,
        stoolMat,
    );

    // B. Collaboration & Briefing Hub (Woven rug, oak round table, laptops, whiteboard)
    const hubRugTex = makeRugTexture(isDark ? '#064e3b' : '#d1fae5', '#10b981');
    const hubRugGeo = new THREE.BoxGeometry(6.8, 0.025, 5.0);
    const hubRugMat = new THREE.MeshStandardMaterial({
        map: hubRugTex,
        roughness: 0.95,
    });
    const hubRug = new THREE.Mesh(hubRugGeo, hubRugMat);
    hubRug.position.set(0.5, 0.015, 5.2);
    hubRug.receiveShadow = true;
    scene.add(hubRug);

    const hubTableGeo = new THREE.CylinderGeometry(1.45, 1.45, 0.09, 28);
    const hubTableMat = new THREE.MeshStandardMaterial({
        color: isDark ? 0x78350f : 0xd97706,
        roughness: 0.45,
    });
    const hubTable = new THREE.Mesh(hubTableGeo, hubTableMat);
    hubTable.position.set(0.5, 0.72, 5.0);
    hubTable.castShadow = true;
    scene.add(hubTable);

    const hubPedGeo = new THREE.CylinderGeometry(0.22, 0.36, 0.7, 16);
    const hubPed = new THREE.Mesh(hubPedGeo, legMat);
    hubPed.position.set(0.5, 0.35, 5.0);
    scene.add(hubPed);

    const wbTex = makeWhiteboardTexture();
    const wbGeo = new THREE.BoxGeometry(2.8, 1.4, 0.08);
    const wbMat = new THREE.MeshStandardMaterial({ map: wbTex });
    const whiteboard = new THREE.Mesh(wbGeo, wbMat);
    whiteboard.position.set(0.5, 1.35, 2.75);
    whiteboard.castShadow = true;
    scene.add(whiteboard);

    const wbStandGeo = new THREE.BoxGeometry(0.08, 1.6, 0.08);
    [-1.1, 1.1].forEach((dx) => {
        const stand = new THREE.Mesh(wbStandGeo, mullionMat);
        stand.position.set(0.5 + dx, 0.8, 2.75);
        scene.add(stand);
    });

    [
        [-1.35, 4.3],
        [2.35, 4.3],
        [-1.35, 6.0],
        [2.35, 6.0],
    ].forEach(([dx, dz], i) => {
        amenitySpots.push({
            id: `hub-${i}`,
            activity: 'socialize',
            pos: new THREE.Vector3(0.5 + dx, 0, dz),
            lookAt: new THREE.Vector3(0.5, 0, 5.0),
            occupiedBy: null,
        });
    });
    addZoneSign(
        0.5,
        0.45,
        7.35,
        'Collaboration Hub',
        'Briefings & lounge dialogue',
        '#10b981',
    );
    disposables.push(
        hubRugTex,
        hubRugGeo,
        hubRugMat,
        hubTableGeo,
        hubTableMat,
        hubPedGeo,
        wbTex,
        wbGeo,
        wbMat,
        wbStandGeo,
    );

    // C. Gaming & Arcade Station (Animated live game TV + credenza + arcade cabinet + beanbags)
    const gameRugTex = makeRugTexture(
        isDark ? '#2e1065' : '#ede9fe',
        '#8b5cf6',
    );
    const gameRugGeo = new THREE.BoxGeometry(7.4, 0.025, 4.8);
    const gameRugMat = new THREE.MeshStandardMaterial({
        map: gameRugTex,
        roughness: 0.95,
    });
    const gameRug = new THREE.Mesh(gameRugGeo, gameRugMat);
    gameRug.position.set(8.2, 0.015, 4.0);
    gameRug.receiveShadow = true;
    scene.add(gameRug);

    const credenzaGeo = new THREE.BoxGeometry(3.4, 0.55, 0.75);
    const credenzaMat = new THREE.MeshStandardMaterial({
        color: 0x18181b,
        roughness: 0.5,
    });
    const credenza = new THREE.Mesh(credenzaGeo, credenzaMat);
    credenza.position.set(8.2, 0.28, 2.1);
    credenza.castShadow = true;
    scene.add(credenza);

    const tvBezelGeo = new THREE.BoxGeometry(3.3, 1.55, 0.1);
    const tvBezel = new THREE.Mesh(tvBezelGeo, monitorFrameMat);
    tvBezel.position.set(8.2, 1.4, 2.05);
    tvBezel.castShadow = true;
    scene.add(tvBezel);

    const liveGame = createLiveGameScreen();
    const tvScreenGeo = new THREE.PlaneGeometry(3.1, 1.38);
    const tvScreenMat = new THREE.MeshStandardMaterial({
        map: liveGame.texture,
        emissive: 0xffffff,
        emissiveMap: liveGame.texture,
        emissiveIntensity: 0.85,
    });
    const tvScreen = new THREE.Mesh(tvScreenGeo, tvScreenMat);
    tvScreen.position.set(8.2, 1.4, 2.11);
    scene.add(tvScreen);

    // Arcade cabinet
    const arcadeBodyGeo = new THREE.BoxGeometry(0.95, 1.85, 0.8);
    const arcadeBodyMat = new THREE.MeshStandardMaterial({
        color: 0x1e1b4b,
        roughness: 0.4,
    });
    const arcade = new THREE.Mesh(arcadeBodyGeo, arcadeBodyMat);
    arcade.position.set(11.1, 0.93, 2.3);
    arcade.castShadow = true;
    scene.add(arcade);

    const arcadeTex = makeArcadeScreenTexture();
    const arcadeScreenGeo = new THREE.PlaneGeometry(0.76, 1.15);
    const arcadeScreenMat = new THREE.MeshStandardMaterial({
        map: arcadeTex,
        emissive: 0xffffff,
        emissiveMap: arcadeTex,
        emissiveIntensity: 0.75,
    });
    const arcadeScreen = new THREE.Mesh(arcadeScreenGeo, arcadeScreenMat);
    arcadeScreen.position.set(11.1, 1.25, 2.71);
    scene.add(arcadeScreen);

    const beanColors = [0x7c3aed, 0xdb2777, 0x2563eb];
    const beanGeo = new THREE.SphereGeometry(0.45, 16, 12);
    [-1.45, 0, 1.45].forEach((dx, i) => {
        const bMat = new THREE.MeshStandardMaterial({
            color: beanColors[i],
            roughness: 0.85,
        });
        const bean = new THREE.Mesh(beanGeo, bMat);
        bean.scale.set(1.1, 0.62, 1.1);
        bean.position.set(8.2 + dx, 0.25, 4.3);
        bean.castShadow = true;
        scene.add(bean);
        disposables.push(bMat);
        amenitySpots.push({
            id: `gaming-${i}`,
            activity: 'gaming',
            pos: new THREE.Vector3(8.2 + dx, 0, 3.4),
            lookAt: new THREE.Vector3(8.2 + dx * 0.35, 0, 2.1),
            occupiedBy: null,
        });
    });
    addZoneSign(
        8.2,
        0.45,
        6.1,
        'Gaming Station',
        'Live arcade & console breaks',
        '#a855f7',
    );
    disposables.push(
        gameRugTex,
        gameRugGeo,
        gameRugMat,
        credenzaGeo,
        credenzaMat,
        tvBezelGeo,
        liveGame.texture,
        tvScreenGeo,
        tvScreenMat,
        arcadeBodyGeo,
        arcadeBodyMat,
        arcadeTex,
        arcadeScreenGeo,
        arcadeScreenMat,
        beanGeo,
    );

    // D. Nap & Recharge Lounge (Cozy rug, upholstered daybeds with pillows, warm lamp)
    const napRugTex = makeRugTexture(isDark ? '#172554' : '#dbeafe', '#3b82f6');
    const napRugGeo = new THREE.BoxGeometry(7.4, 0.025, 3.6);
    const napRugMat = new THREE.MeshStandardMaterial({
        map: napRugTex,
        roughness: 0.95,
    });
    const napRug = new THREE.Mesh(napRugGeo, napRugMat);
    napRug.position.set(8.2, 0.015, 8.7);
    napRug.receiveShadow = true;
    scene.add(napRug);

    const podBaseGeo = new THREE.BoxGeometry(1.85, 0.38, 1.15);
    const podBaseMat = new THREE.MeshStandardMaterial({
        color: isDark ? 0x1e3a8a : 0x60a5fa,
        roughness: 0.85,
    });
    const pillowGeo = new THREE.BoxGeometry(0.45, 0.18, 0.72);
    const pillowMat = new THREE.MeshStandardMaterial({
        color: 0xf8fafc,
        roughness: 0.9,
    });
    [-2.2, 0, 2.2].forEach((dx, i) => {
        const pod = new THREE.Mesh(podBaseGeo, podBaseMat);
        pod.position.set(8.2 + dx, 0.2, 8.6);
        pod.castShadow = true;
        scene.add(pod);

        const pillow = new THREE.Mesh(pillowGeo, pillowMat);
        pillow.position.set(8.2 + dx - 0.58, 0.46, 8.6);
        scene.add(pillow);

        amenitySpots.push({
            id: `nap-${i}`,
            activity: 'nap',
            pos: new THREE.Vector3(8.2 + dx, 0, 8.6),
            lookAt: new THREE.Vector3(8.2 + dx, 0, 7.0),
            occupiedBy: null,
            lift: 0.4,
        });
    });
    addZoneSign(
        8.2,
        0.45,
        10.25,
        'Nap & Recharge',
        'Daybeds & quiet rest',
        '#3b82f6',
    );
    disposables.push(
        napRugTex,
        napRugGeo,
        napRugMat,
        podBaseGeo,
        podBaseMat,
        pillowGeo,
        pillowMat,
    );

    // Decorative potted plants
    const potGeo = new THREE.CylinderGeometry(0.32, 0.24, 0.5, 16);
    const potMat = new THREE.MeshStandardMaterial({
        color: 0x9a3412,
        roughness: 0.7,
    });
    const leafGeo = new THREE.DodecahedronGeometry(0.52, 0);
    const leafMat = new THREE.MeshStandardMaterial({
        color: 0x15803d,
        roughness: 0.8,
    });
    PLANT_POSITIONS.forEach(([px, pz]) => {
        const pot = new THREE.Mesh(potGeo, potMat);
        pot.position.set(px, 0.25, pz);
        pot.castShadow = true;
        scene.add(pot);

        const leaves = new THREE.Mesh(leafGeo, leafMat);
        leaves.position.set(px, 0.85, pz);
        leaves.castShadow = true;
        scene.add(leaves);
    });
    disposables.push(potGeo, potMat, leafGeo, leafMat);

    // ------------------------------------------------------------------
    // 2.5 Navigation Grid & A* Obstacle Avoidance
    // ------------------------------------------------------------------
    const navGrid = buildOfficeNavGrid(officeCoords);

    /**
     * Plans a route and reports whether the bot can actually get there. An
     * unreachable goal leaves the actor where it is instead of walking it
     * straight through the furniture.
     */
    const trySetDestination = (
        actor: BotActor,
        dest: THREE.Vector3,
        lookAt: THREE.Vector3,
    ): boolean => {
        actor.target.copy(dest);
        actor.lookAt.copy(lookAt);
        actor.path = findPath(navGrid, actor.pos, dest).map(
            (point) => new THREE.Vector3(point.x, 0, point.z),
        );

        if (
            actor.path.length === 0 &&
            Math.hypot(dest.x - actor.pos.x, dest.z - actor.pos.z) > 0.25
        ) {
            actor.target.copy(actor.pos);

            return false;
        }

        return true;
    };

    const setActorDestination = (
        actor: BotActor,
        dest: THREE.Vector3,
        lookAt: THREE.Vector3,
    ): void => {
        trySetDestination(actor, dest, lookAt);
    };

    // ------------------------------------------------------------------
    // 3. Bot Actors with Distinct Outfit Colors & Autonomous Decisions
    // ------------------------------------------------------------------
    const actors = new Map<number, BotActor>();
    // Cached for the hover raycast: rebuilding this array on every pointer move
    // was the most expensive thing the canvas did.
    let actorGroups: THREE.Object3D[] = [];
    const bubbles: SpeechBubble[] = [];
    const seenMessageIds = new Set<number>();
    const pendingBubbleTimeouts = new Set<number>();
    let firstSync = true;
    let dialogueCounter = 0;

    const releaseSpot = (actor: BotActor): void => {
        if (!actor.spotId) return;
        const spot = amenitySpots.find((s) => s.id === actor.spotId);
        if (spot && spot.occupiedBy === actor.id) {
            spot.occupiedBy = null;
        }
        actor.spotId = null;
    };

    const refreshNameplate = (actor: BotActor): void => {
        // While en route the badge names the destination, so a walking bot no
        // longer claims to be somewhere it has not reached yet.
        const walking = actor.path.length > 0;
        const tag =
            actor.data.op_state === 'sleeping'
                ? walking
                    ? `→ ${ACTIVITY_BADGE[actor.activity]}`
                    : ACTIVITY_BADGE[actor.activity]
                : actor.data.op_label;
        const labelKey = `${actor.data.name}|${tag}|${actor.data.is_coordinator ? 1 : 0}`;
        if (labelKey === actor.labelKey) {
            return;
        }
        actor.labelKey = labelKey;
        const outfitHex = `#${actor.outfitColor.toString(16).padStart(6, '0')}`;
        const tex = makeNameplateTexture(
            actor.data.name,
            tag,
            outfitHex,
            actor.data.is_coordinator,
            isDark,
        );
        actor.nameMat.map?.dispose();
        actor.nameMat.map = tex;
        actor.nameMat.needsUpdate = true;
    };

    const assignOfficeSign = (
        office: OfficeSlot,
        bot: OfficeBotState,
    ): void => {
        // The role title is a full sentence, which the small door plate can only
        // truncate; the name stays legible from the overview zoom.
        const tex = makeOfficeSignTexture(bot.name, bot.is_coordinator, isDark);
        if (office.signSprite && office.signMat) {
            office.signMat.map?.dispose();
            office.signMat.map = tex;
            office.signMat.needsUpdate = true;
            return;
        }
        const mat = new THREE.SpriteMaterial({
            map: tex,
            transparent: true,
            depthWrite: false,
        });
        const sprite = new THREE.Sprite(mat);
        sprite.position.set(0, 1.5, -1.72);
        sprite.scale.set(2.3, 0.52, 1);
        office.group.add(sprite);
        scaleTracked.push({ obj: sprite, baseW: 2.3, baseH: 0.52 });
        office.signSprite = sprite;
        office.signMat = mat;
        disposables.push(mat);
    };

    const pickIdleDecision = (actor: BotActor): void => {
        releaseSpot(actor);

        const choices: IdleActivity[] = [
            'coffee',
            'gaming',
            'nap',
            'socialize',
            'desk',
        ];
        const choice = choices[Math.floor(Math.random() * choices.length)];

        if (choice !== 'desk') {
            const freeSpots = amenitySpots.filter(
                (s) => s.activity === choice && s.occupiedBy === null,
            );

            if (freeSpots.length > 0) {
                const chosen =
                    freeSpots[Math.floor(Math.random() * freeSpots.length)];

                if (trySetDestination(actor, chosen.pos, chosen.lookAt)) {
                    chosen.occupiedBy = actor.id;
                    actor.spotId = chosen.id;
                    actor.activity = choice;
                    actor.seatLift = chosen.lift ?? 0;
                    refreshNameplate(actor);

                    return;
                }
            }
        }

        const office = officeSlots[actor.officeIndex % officeSlots.length];
        actor.activity = 'desk';
        actor.seatLift = 0;
        setActorDestination(actor, office.seatPos, office.lookAt);
        refreshNameplate(actor);
    };

    const contactShadowTex = makeContactShadowTexture();
    const contactShadowGeo = new THREE.PlaneGeometry(1.15, 1.15);
    const contactShadowMat = new THREE.MeshBasicMaterial({
        map: contactShadowTex,
        transparent: true,
        opacity: 0.5,
        depthWrite: false,
    });
    disposables.push(contactShadowTex, contactShadowGeo, contactShadowMat);

    // Bots that need a human get a red marker above their head, visible from
    // the overview zoom where the ring colour is too subtle to spot.
    const beaconGeo = new THREE.OctahedronGeometry(0.1, 0);
    const beaconMat = new THREE.MeshStandardMaterial({
        color: 0xf43f5e,
        emissive: 0xf43f5e,
        emissiveIntensity: 1.2,
        transparent: true,
        opacity: 0.95,
    });
    disposables.push(beaconGeo, beaconMat);

    const needsAttention = (state: string): boolean =>
        state === 'error' || state === 'paused';

    const createActor = (
        bot: OfficeBotState,
        officeIndex: number,
        colorIndex: number,
    ): BotActor => {
        const office = officeSlots[officeIndex % officeSlots.length];
        assignOfficeSign(office, bot);

        const outfitColor = bot.is_coordinator
            ? 0xd97706
            : BOT_OUTFIT_PALETTE[colorIndex % BOT_OUTFIT_PALETTE.length];
        const statusColor = STATE_COLORS[bot.op_state] ?? 0x3b82f6;
        // Freed as soon as this bot leaves the floor, not at page teardown.
        const own: Array<{ dispose: () => void }> = [];

        const group = new THREE.Group();
        group.userData = { botId: bot.id };

        const bodyGeo = new THREE.CapsuleGeometry(0.26, 0.44, 6, 12);
        const bodyMat = new THREE.MeshStandardMaterial({
            color: outfitColor,
            roughness: 0.42,
            metalness: 0.12,
        });
        const bodyMesh = new THREE.Mesh(bodyGeo, bodyMat);
        own.push(bodyGeo, bodyMat);
        bodyMesh.position.y = 0.56;
        bodyMesh.castShadow = true;
        bodyMesh.userData = { botId: bot.id };
        group.add(bodyMesh);

        // Arms
        const armGeo = new THREE.CapsuleGeometry(0.07, 0.28, 4, 8);
        own.push(armGeo);
        const armL = new THREE.Mesh(armGeo, bodyMat);
        armL.position.set(-0.33, 0.58, 0);
        armL.castShadow = true;
        group.add(armL);

        const armR = new THREE.Mesh(armGeo, bodyMat);
        armR.position.set(0.33, 0.58, 0);
        armR.castShadow = true;
        group.add(armR);

        const headGeo = new THREE.SphereGeometry(0.23, 16, 16);
        const headMat = new THREE.MeshStandardMaterial({
            color: isDark ? 0xe2e8f0 : 0xffffff,
            roughness: 0.28,
        });
        const headMesh = new THREE.Mesh(headGeo, headMat);
        own.push(headGeo, headMat);
        headMesh.position.y = 1.14;
        headMesh.castShadow = true;
        headMesh.userData = { botId: bot.id };
        group.add(headMesh);

        const visorGeo = new THREE.BoxGeometry(0.31, 0.09, 0.12);
        const visorMat = new THREE.MeshStandardMaterial({
            color: 0x0f172a,
            emissive: statusColor,
            emissiveIntensity: bot.is_active ? 0.75 : 0.15,
        });
        own.push(visorGeo, visorMat);
        const visor = new THREE.Mesh(visorGeo, visorMat);
        visor.position.set(0, 1.15, 0.18);
        visor.userData = { botId: bot.id };
        group.add(visor);

        const ringGeo = new THREE.RingGeometry(0.36, 0.45, 24);
        const ringMat = new THREE.MeshBasicMaterial({
            color: statusColor,
            side: THREE.DoubleSide,
            transparent: true,
            opacity: 0.85,
        });
        own.push(ringGeo, ringMat);
        const ringMesh = new THREE.Mesh(ringGeo, ringMat);
        ringMesh.rotation.x = -Math.PI / 2;
        ringMesh.position.y = 0.05;
        group.add(ringMesh);

        const contactShadow = new THREE.Mesh(
            contactShadowGeo,
            contactShadowMat,
        );
        contactShadow.rotation.x = -Math.PI / 2;
        contactShadow.position.y = 0.015;
        contactShadow.renderOrder = 2;
        group.add(contactShadow);

        let haloMesh: THREE.Mesh | null = null;
        if (bot.is_coordinator) {
            const haloGeo = new THREE.TorusGeometry(0.22, 0.035, 8, 24);
            const haloMat = new THREE.MeshStandardMaterial({
                color: 0xf59e0b,
                emissive: 0xf59e0b,
                emissiveIntensity: 0.65,
            });
            haloMesh = new THREE.Mesh(haloGeo, haloMat);
            haloMesh.rotation.x = Math.PI / 2;
            haloMesh.position.y = 1.48;
            group.add(haloMesh);
            own.push(haloGeo, haloMat);
        }

        const outfitHex = `#${outfitColor.toString(16).padStart(6, '0')}`;
        const nameTex = makeNameplateTexture(
            bot.name,
            bot.op_label,
            outfitHex,
            bot.is_coordinator,
            isDark,
        );
        const nameMat = new THREE.SpriteMaterial({
            map: nameTex,
            transparent: true,
            depthWrite: false,
        });
        const nameSprite = new THREE.Sprite(nameMat);
        nameSprite.position.set(0, 1.92, 0);
        nameSprite.scale.set(2.2, 0.67, 1);
        group.add(nameSprite);

        own.push(nameMat);

        const beaconMesh = new THREE.Mesh(beaconGeo, beaconMat);
        beaconMesh.position.y = 1.66;
        beaconMesh.visible = needsAttention(bot.op_state);
        group.add(beaconMesh);

        group.position.copy(office.seatPos);
        scene.add(group);

        const actor: BotActor = {
            id: bot.id,
            data: bot,
            officeIndex,
            outfitColor,
            group,
            bodyMesh,
            headMesh,
            armL,
            armR,
            ringMesh,
            haloMesh,
            beaconMesh,
            nameSprite,
            nameMat,
            own,
            pos: office.seatPos.clone(),
            target: office.seatPos.clone(),
            lookAt: office.lookAt.clone(),
            activity: 'desk',
            seatLift: 0,
            labelKey: '',
            decisionTimer: 1.5 + officeIndex * 1.4,
            spotId: null,
            phaseOffset: officeIndex * 1.1,
            chatTarget: null,
            chatLookAt: null,
            chatUntil: 0,
            isSprinting: false,
            path: [],
        };

        scaleTracked.push({
            obj: nameSprite,
            baseW: 2.2,
            baseH: 0.67,
            owner: bot.id,
        });

        if (bot.op_state === 'sleeping') {
            pickIdleDecision(actor);
            actor.pos.copy(actor.target);
            actor.path = [];
            actor.group.position.copy(actor.pos);
        }

        return actor;
    };

    const spawnBubble = (
        msg: OfficeChitchatMessage,
        durationMs: number,
    ): void => {
        if (!bubbleLayer || !msg.bot_id) return;
        const existingIdx = bubbles.findIndex((b) => b.botId === msg.bot_id);
        if (existingIdx !== -1) {
            bubbles[existingIdx].element.remove();
            bubbles.splice(existingIdx, 1);
        }

        const actor = actors.get(msg.bot_id);
        const dotColor = actor
            ? `#${actor.outfitColor.toString(16).padStart(6, '0')}`
            : '#f59e0b';

        const el = document.createElement('div');
        el.className =
            'pointer-events-none absolute -translate-x-1/2 -translate-y-full transition-opacity duration-300';
        el.style.maxWidth = '185px';
        el.style.width = 'max-content';
        el.style.padding = '5px 9px';
        el.style.borderRadius = '10px';
        el.style.border = isDark
            ? '1px solid rgba(255, 255, 255, 0.16)'
            : '1px solid rgba(15, 23, 42, 0.12)';
        el.style.boxShadow = '0 6px 18px rgba(0, 0, 0, 0.3)';
        el.style.backgroundColor = isDark
            ? 'rgba(24, 24, 27, 0.95)'
            : 'rgba(255, 255, 255, 0.96)';
        el.style.color = isDark ? '#f4f4f5' : '#18181b';
        el.style.fontSize = '11px';
        el.style.lineHeight = '1.3';

        const headerEl = document.createElement('div');
        headerEl.style.display = 'flex';
        headerEl.style.alignItems = 'center';
        headerEl.style.gap = '5px';
        headerEl.style.marginBottom = '2px';

        const dotEl = document.createElement('span');
        dotEl.style.display = 'inline-block';
        dotEl.style.width = '6px';
        dotEl.style.height = '6px';
        dotEl.style.borderRadius = '9999px';
        dotEl.style.flexShrink = '0';
        dotEl.style.backgroundColor = dotColor;

        const nameEl = document.createElement('span');
        nameEl.style.fontWeight = '600';
        nameEl.style.fontSize = '9px';
        nameEl.style.textTransform = 'uppercase';
        nameEl.style.letterSpacing = '0.04em';
        nameEl.style.color = isDark ? '#fbbf24' : '#d97706';
        nameEl.textContent = msg.bot_name;

        headerEl.appendChild(dotEl);
        headerEl.appendChild(nameEl);

        const bodyEl = document.createElement('div');
        bodyEl.style.color = isDark ? '#f4f4f5' : '#27272a';
        bodyEl.textContent = msg.body;

        const tailEl = document.createElement('div');
        tailEl.style.position = 'absolute';
        tailEl.style.left = '50%';
        tailEl.style.top = '100%';
        tailEl.style.transform = 'translateX(-50%)';
        tailEl.style.width = '0';
        tailEl.style.height = '0';
        tailEl.style.borderLeft = '5px solid transparent';
        tailEl.style.borderRight = '5px solid transparent';
        tailEl.style.borderTop = isDark
            ? '6px solid rgba(24, 24, 27, 0.95)'
            : '6px solid rgba(255, 255, 255, 0.96)';

        el.appendChild(headerEl);
        el.appendChild(bodyEl);
        el.appendChild(tailEl);
        bubbleLayer.appendChild(el);

        bubbles.push({
            messageId: msg.id,
            botId: msg.bot_id,
            botName: msg.bot_name,
            body: msg.body,
            kind: 'dialogue',
            expiresAt: performance.now() + durationMs,
            element: el,
        });
    };

    const clearWorkBubble = (botId: number): void => {
        const idx = bubbles.findIndex(
            (b) => b.botId === botId && b.kind !== 'dialogue',
        );
        if (idx !== -1) {
            bubbles[idx].element.remove();
            bubbles.splice(idx, 1);
        }
    };

    const spawnWorkBubble = (bot: OfficeBotState, durationMs = 15000): void => {
        if (!bubbleLayer) return;
        const existingDialogue = bubbles.find(
            (b) => b.botId === bot.id && b.kind === 'dialogue',
        );
        if (existingDialogue) return;

        clearWorkBubble(bot.id);

        const isQueued = bot.op_state === 'queued';
        const el = document.createElement('div');
        el.className =
            'pointer-events-none absolute -translate-x-1/2 -translate-y-full transition-opacity duration-300';
        el.style.maxWidth = '185px';
        el.style.width = 'max-content';
        el.style.padding = '5px 9px';
        el.style.borderRadius = '10px';
        el.style.border = isQueued
            ? '1px solid rgba(251, 191, 36, 0.5)'
            : '1px solid rgba(52, 211, 153, 0.5)';
        el.style.boxShadow = '0 6px 18px rgba(0, 0, 0, 0.3)';
        el.style.backgroundColor = isDark
            ? 'rgba(24, 24, 27, 0.95)'
            : isQueued
              ? 'rgba(255, 251, 235, 0.96)'
              : 'rgba(236, 253, 245, 0.96)';
        el.style.fontSize = '11px';
        el.style.lineHeight = '1.3';

        const headerEl = document.createElement('div');
        headerEl.style.fontWeight = '600';
        headerEl.style.fontSize = '9px';
        headerEl.style.textTransform = 'uppercase';
        headerEl.style.letterSpacing = '0.04em';
        headerEl.style.marginBottom = '2px';
        headerEl.style.color = isQueued
            ? isDark
                ? '#fbbf24'
                : '#b45309'
            : isDark
              ? '#34d399'
              : '#047857';
        headerEl.textContent = isQueued
            ? `⏳ ${bot.name} · Waiting`
            : `⚡ ${bot.name} · Working`;

        const bodyEl = document.createElement('div');
        bodyEl.className = 'line-clamp-2';
        bodyEl.style.color = isDark ? '#f4f4f5' : '#27272a';
        bodyEl.textContent = bot.op_detail || 'Handling assigned task…';

        el.appendChild(headerEl);
        el.appendChild(bodyEl);
        bubbleLayer.appendChild(el);

        bubbles.push({
            messageId: -bot.id,
            botId: bot.id,
            botName: bot.name,
            body: bot.op_detail,
            kind: isQueued ? 'queued' : 'working',
            expiresAt: performance.now() + durationMs,
            element: el,
        });
    };

    const update = (state: OfficeState): void => {
        const nextIds = new Set(state.bots.map((b) => b.id));

        for (const [id, actor] of actors.entries()) {
            if (!nextIds.has(id)) {
                releaseSpot(actor);
                scene.remove(actor.group);
                actor.own.forEach((resource) => resource.dispose());
                actor.nameMat.map?.dispose();
                actors.delete(id);
                for (let i = scaleTracked.length - 1; i >= 0; i--) {
                    if (scaleTracked[i].owner === id) {
                        scaleTracked.splice(i, 1);
                    }
                }
            }
        }

        const assignments = planAssignments(
            state.bots,
            officeSlots.length,
            BOT_OUTFIT_PALETTE.length,
        );

        state.bots.forEach((bot) => {
            const assignment = assignments.get(bot.id) ?? {
                officeIndex: 0,
                colorIndex: 0,
            };
            const existing = actors.get(bot.id);
            const statusColor = STATE_COLORS[bot.op_state] ?? 0x3b82f6;

            if (!existing) {
                const created = createActor(
                    bot,
                    assignment.officeIndex,
                    assignment.colorIndex,
                );
                actors.set(bot.id, created);
                if (bot.op_state === 'working' || bot.op_state === 'queued') {
                    spawnWorkBubble(bot, 14000);
                }
                return;
            }

            const prevState = existing.data.op_state;
            const prevDetail = existing.data.op_detail;
            existing.data = bot;
            (
                existing.ringMesh.material as THREE.MeshBasicMaterial
            ).color.setHex(statusColor);
            existing.beaconMesh.visible = needsAttention(bot.op_state);

            const office =
                officeSlots[existing.officeIndex % officeSlots.length];
            const screenTex =
                bot.op_state === 'working'
                    ? screenTexGreen
                    : bot.is_coordinator
                      ? screenTexGold
                      : screenTexBlue;
            office.screenMat.map = screenTex;
            office.screenMat.emissiveMap = screenTex;
            office.screenMat.needsUpdate = true;

            if (bot.op_state !== 'sleeping') {
                const chatting =
                    existing.chatTarget !== null &&
                    performance.now() < existing.chatUntil;

                if (!chatting) {
                    releaseSpot(existing);
                    existing.chatTarget = null;
                    existing.chatLookAt = null;
                    existing.activity = 'desk';
                    existing.seatLift = 0;
                    setActorDestination(
                        existing,
                        office.seatPos,
                        office.lookAt,
                    );
                }

                if (
                    (bot.op_state === 'working' || bot.op_state === 'queued') &&
                    prevState === 'sleeping'
                ) {
                    existing.isSprinting = true;
                }

                if (bot.op_state === 'working' || bot.op_state === 'queued') {
                    if (
                        prevState !== bot.op_state ||
                        prevDetail !== bot.op_detail
                    ) {
                        spawnWorkBubble(bot, 15000);
                    }
                } else {
                    clearWorkBubble(bot.id);
                }

                refreshNameplate(existing);
            } else if (prevState !== 'sleeping') {
                existing.isSprinting = false;
                clearWorkBubble(bot.id);
                pickIdleDecision(existing);
            }
        });

        actorGroups = Array.from(actors.values()).map((actor) => actor.group);

        const newMessages: OfficeChitchatMessage[] = [];
        for (const msg of state.recent_chitchat ?? []) {
            if (!seenMessageIds.has(msg.id)) {
                seenMessageIds.add(msg.id);
                newMessages.push(msg);
            }
        }

        // Chitchat ids only need remembering long enough to spot repeats.
        while (seenMessageIds.size > 200) {
            const oldest = seenMessageIds.values().next().value;

            if (oldest === undefined) {
                break;
            }

            seenMessageIds.delete(oldest);
        }

        if (firstSync) {
            firstSync = false;
            const latestTwo = newMessages.slice(-2);
            const nowMs = Date.now();
            latestTwo.forEach((msg, i) => {
                const ageMs = msg.posted_at_iso
                    ? nowMs - Date.parse(msg.posted_at_iso)
                    : Infinity;
                if (ageMs < 10 * 60 * 1000) {
                    const delay = i === 0 ? 0 : 1500;
                    const tId = window.setTimeout(() => {
                        pendingBubbleTimeouts.delete(tId);
                        spawnBubble(msg, 11000);
                    }, delay);
                    pendingBubbleTimeouts.add(tId);
                }
            });
        } else if (newMessages.length > 0) {
            const pair = newMessages.slice(-2);
            const speakerA = pair[0]?.bot_id
                ? actors.get(pair[0].bot_id)
                : undefined;
            const speakerB = pair[1]?.bot_id
                ? actors.get(pair[1].bot_id)
                : undefined;

            if (speakerA && speakerB && speakerA.id !== speakerB.id) {
                const useCoffeeSpot = dialogueCounter++ % 2 === 1;
                const posA = useCoffeeSpot
                    ? new THREE.Vector3(6.2, 0, -0.5)
                    : new THREE.Vector3(-1.65, 0, 5.0);
                const posB = useCoffeeSpot
                    ? new THREE.Vector3(8.8, 0, -0.5)
                    : new THREE.Vector3(2.65, 0, 5.0);
                speakerA.chatTarget = posA;
                speakerA.chatLookAt = posB;
                speakerA.path = findPath(navGrid, speakerA.pos, posA).map(
                    (point) => new THREE.Vector3(point.x, 0, point.z),
                );
                speakerB.chatTarget = posB;
                speakerB.chatLookAt = posA;
                speakerB.path = findPath(navGrid, speakerB.pos, posB).map(
                    (point) => new THREE.Vector3(point.x, 0, point.z),
                );
                const until = performance.now() + 13500;
                speakerA.chatUntil = until;
                speakerB.chatUntil = until;
            }

            pair.forEach((msg, i) => {
                const delay = i === 0 ? 0 : 2200;
                const tId = window.setTimeout(() => {
                    pendingBubbleTimeouts.delete(tId);
                    spawnBubble(msg, 11000);
                }, delay);
                pendingBubbleTimeouts.add(tId);
            });
        }
    };

    const CAMERA_STORAGE_KEY = 'bot_operations_camera';
    const CAMERA_PRESETS: Record<
        CameraPreset,
        { position: [number, number, number]; target: [number, number, number] }
    > = {
        overview: { position: [0, 20.5, 23.5], target: [0, 0.5, 0] },
        offices: { position: [-3.0, 13.5, 9.0], target: [-3.0, 0.5, -4.5] },
        commons: { position: [3.5, 11.5, 12.5], target: [3.5, 0.5, 2.2] },
        recreation: { position: [8.2, 9.5, 14.2], target: [8.2, 0.5, 5.8] },
        reset: { position: [0, 20.5, 23.5], target: [0, 0.5, 0] },
    };

    let cameraTween: {
        fromPos: THREE.Vector3;
        toPos: THREE.Vector3;
        fromTarget: THREE.Vector3;
        toTarget: THREE.Vector3;
        startedAt: number;
        duration: number;
    } | null = null;

    const isFiniteTriple = (
        value: unknown,
    ): value is [number, number, number] =>
        Array.isArray(value) &&
        value.length === 3 &&
        value.every((entry) => Number.isFinite(entry));

    const persistCamera = (): void => {
        try {
            window.localStorage.setItem(
                CAMERA_STORAGE_KEY,
                JSON.stringify({
                    position: camera.position.toArray(),
                    target: controls.target.toArray(),
                }),
            );
        } catch {
            // Storage can be unavailable in private mode; the view just resets.
        }
    };

    /** Picks up where the last visit left off, when that view is still valid. */
    const restoreCamera = (): boolean => {
        try {
            const raw = window.localStorage.getItem(CAMERA_STORAGE_KEY);

            if (!raw) {
                return false;
            }

            const saved = JSON.parse(raw) as {
                position?: unknown;
                target?: unknown;
            };

            if (
                !isFiniteTriple(saved.position) ||
                !isFiniteTriple(saved.target)
            ) {
                return false;
            }

            camera.position.fromArray(saved.position);
            controls.target.fromArray(saved.target);
            controls.update();

            return true;
        } catch {
            return false;
        }
    };

    const setCameraPreset = (preset: CameraPreset): void => {
        const pose = CAMERA_PRESETS[preset] ?? CAMERA_PRESETS.overview;
        const toPos = new THREE.Vector3().fromArray(pose.position);
        const toTarget = new THREE.Vector3().fromArray(pose.target);

        if (reduceMotion) {
            cameraTween = null;
            camera.position.copy(toPos);
            controls.target.copy(toTarget);
            controls.update();
            persistCamera();

            return;
        }

        cameraTween = {
            fromPos: camera.position.clone(),
            toPos,
            fromTarget: controls.target.clone(),
            toTarget,
            startedAt: performance.now(),
            duration: 520,
        };
    };

    controls.addEventListener('start', () => {
        cameraTween = null;
    });
    controls.addEventListener('end', persistCamera);

    restoreCamera();

    const raycaster = new THREE.Raycaster();
    const pointer = new THREE.Vector2();
    let pointerDownPos = { x: 0, y: 0 };
    let pointerOverCanvas = false;
    let hoverDirty = false;
    let hoverClient = { x: 0, y: 0 };
    let hoveredBotId: number | null = null;
    let keyboardFocusId: number | null = null;
    let lastHoverAt = 0;

    const findBotIdFromHit = (object: THREE.Object3D | null): number | null => {
        let cur: THREE.Object3D | null = object;

        while (cur) {
            if (typeof cur.userData?.botId === 'number') {
                return cur.userData.botId as number;
            }

            cur = cur.parent;
        }

        return null;
    };

    const pickBotAtPointer = (): number | null => {
        raycaster.setFromCamera(pointer, camera);
        const hits = raycaster.intersectObjects(actorGroups, true);

        return hits.length > 0 ? findBotIdFromHit(hits[0].object) : null;
    };

    const setPointerFromEvent = (e: PointerEvent): void => {
        const rect = renderer.domElement.getBoundingClientRect();

        pointer.x = ((e.clientX - rect.left) / rect.width) * 2 - 1;
        pointer.y = -((e.clientY - rect.top) / rect.height) * 2 + 1;
        hoverClient = { x: e.clientX, y: e.clientY };
    };

    const hideTooltip = (): void => {
        tooltipEl.style.display = 'none';
        hoveredBotId = null;
    };

    /** Runs at most once per frame so a fast mouse cannot flood the raycaster. */
    const updateHover = (): void => {
        if (!pointerOverCanvas) {
            hideTooltip();
            renderer.domElement.style.cursor = 'grab';

            return;
        }

        const botId = pickBotAtPointer();
        renderer.domElement.style.cursor = botId !== null ? 'pointer' : 'grab';

        const actor = botId !== null ? actors.get(botId) : undefined;

        if (!actor) {
            hideTooltip();

            return;
        }

        if (botId !== hoveredBotId) {
            tooltipTitleEl.textContent = `${actor.data.name} · ${actor.data.op_label}`;
            tooltipBodyEl.textContent =
                actor.data.op_detail || 'No active task';
        }

        hoveredBotId = botId;
        const rect = renderer.domElement.getBoundingClientRect();
        tooltipEl.style.left = `${Math.round(hoverClient.x - rect.left)}px`;
        tooltipEl.style.top = `${Math.round(hoverClient.y - rect.top - 10)}px`;
        tooltipEl.style.display = 'block';
    };

    const onPointerDown = (e: PointerEvent): void => {
        pointerDownPos = { x: e.clientX, y: e.clientY };
    };

    const onPointerUp = (e: PointerEvent): void => {
        const moved = Math.hypot(
            e.clientX - pointerDownPos.x,
            e.clientY - pointerDownPos.y,
        );

        if (moved > 6) {
            return;
        }

        setPointerFromEvent(e);
        const botId = pickBotAtPointer();

        if (botId !== null) {
            callbacks.onSelectBot?.(botId);
        }
    };

    const onPointerMove = (e: PointerEvent): void => {
        setPointerFromEvent(e);
        pointerOverCanvas = true;
        hoverDirty = true;
    };

    const onPointerLeave = (): void => {
        pointerOverCanvas = false;
        hoverDirty = true;
    };

    const announce = (text: string): void => {
        liveRegion.textContent = text;
    };

    const onKeyDown = (e: KeyboardEvent): void => {
        const ids = Array.from(actors.keys()).sort((a, b) => a - b);

        if (ids.length === 0) {
            return;
        }

        if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
            e.preventDefault();
            const currentIndex =
                keyboardFocusId === null ? -1 : ids.indexOf(keyboardFocusId);
            const nextIndex =
                e.key === 'ArrowRight'
                    ? (currentIndex + 1) % ids.length
                    : currentIndex <= 0
                      ? ids.length - 1
                      : currentIndex - 1;
            keyboardFocusId = ids[nextIndex];

            const actor = actors.get(keyboardFocusId);
            announce(
                actor
                    ? `${actor.data.name}, ${actor.data.op_label}. Press Enter to open.`
                    : '',
            );

            return;
        }

        if ((e.key === 'Enter' || e.key === ' ') && keyboardFocusId !== null) {
            e.preventDefault();
            callbacks.onSelectBot?.(keyboardFocusId);

            return;
        }

        if (e.key === 'Escape') {
            keyboardFocusId = null;
            announce('');
        }
    };

    // A lost GPU context leaves a dead canvas behind; the page remounts the
    // scene instead of showing a black rectangle until the tab is reloaded.
    const onContextLost = (event: Event): void => {
        event.preventDefault();
        stopLoop();
        callbacks.onContextLost?.();
    };

    renderer.domElement.tabIndex = 0;
    renderer.domElement.setAttribute('role', 'application');
    renderer.domElement.setAttribute(
        'aria-label',
        'Interactive 3D office floor. Use the left and right arrow keys to step through bots and Enter to open one.',
    );

    renderer.domElement.addEventListener('pointerdown', onPointerDown);
    renderer.domElement.addEventListener('pointerup', onPointerUp);
    renderer.domElement.addEventListener('pointermove', onPointerMove);
    renderer.domElement.addEventListener('pointerleave', onPointerLeave);
    renderer.domElement.addEventListener('keydown', onKeyDown);
    renderer.domElement.addEventListener(
        'webglcontextlost',
        onContextLost,
        false,
    );

    const resize = (): void => {
        const w = Math.max(container.clientWidth, 320);
        const h = Math.max(container.clientHeight, 360);
        camera.aspect = w / h;
        camera.updateProjectionMatrix();
        renderer.setSize(w, h);
    };

    const resizeObserver =
        typeof ResizeObserver !== 'undefined'
            ? new ResizeObserver(() => resize())
            : null;
    resizeObserver?.observe(container);

    let rafId = 0;
    let prevTime = performance.now();
    let loopRunning = false;
    let destroyed = false;
    let intersecting = true;
    let pageVisible = document.visibilityState !== 'hidden';
    let pixelRatioStep = maxPixelRatio;
    let perfWarmup = 60;
    let perfSamples = 0;
    let perfTotal = 0;
    const projVec = new THREE.Vector3();
    const spriteWorldPos = new THREE.Vector3();

    const startLoop = (): void => {
        if (loopRunning || destroyed) {
            return;
        }
        loopRunning = true;
        prevTime = performance.now();
        rafId = requestAnimationFrame(animate);
    };

    const stopLoop = (): void => {
        if (!loopRunning) {
            return;
        }
        loopRunning = false;
        cancelAnimationFrame(rafId);
    };

    const syncLoop = (): void => {
        if (destroyed) {
            return;
        }
        if (intersecting && pageVisible) {
            resize();
            startLoop();
        } else {
            stopLoop();
        }
    };

    const intersectionObserver =
        typeof IntersectionObserver !== 'undefined'
            ? new IntersectionObserver(
                  (entries) => {
                      const last = entries[entries.length - 1];
                      intersecting = last?.isIntersecting ?? true;
                      syncLoop();
                  },
                  { threshold: 0.01 },
              )
            : null;
    intersectionObserver?.observe(container);

    const onVisibilityChange = (): void => {
        pageVisible = document.visibilityState !== 'hidden';
        syncLoop();
    };
    document.addEventListener('visibilitychange', onVisibilityChange);

    const animate = (now: number): void => {
        if (!loopRunning) {
            return;
        }
        rafId = requestAnimationFrame(animate);
        const dt = Math.min((now - prevTime) / 1000, 0.1);
        prevTime = now;
        const elapsed = now / 1000;

        // Hover work is capped at one raycast per frame (and re-checked twice a
        // second) instead of once per pointer event.
        if (hoverDirty || (pointerOverCanvas && now - lastHoverAt > 500)) {
            hoverDirty = false;
            lastHoverAt = now;
            updateHover();
        }

        if (pixelRatioStep > 1) {
            if (perfWarmup > 0) {
                perfWarmup--;
            } else {
                perfSamples++;
                perfTotal += dt;

                if (perfSamples >= 90) {
                    // Slower than ~42fps: drop the drawing buffer instead of
                    // grinding on a device that cannot afford it.
                    if (perfTotal / perfSamples > 0.024) {
                        pixelRatioStep = 1;
                        renderer.setPixelRatio(1);
                        resize();
                    }

                    perfSamples = 0;
                    perfTotal = 0;
                }
            }
        }

        liveGame.tick(elapsed);

        for (const actor of actors.values()) {
            if (actor.chatTarget && now > actor.chatUntil) {
                actor.chatTarget = null;
                actor.chatLookAt = null;
                if (actor.data.op_state === 'sleeping') {
                    pickIdleDecision(actor);
                }
            }

            if (!actor.chatTarget && actor.data.op_state === 'sleeping') {
                actor.decisionTimer -= dt;
                if (actor.decisionTimer <= 0) {
                    actor.decisionTimer = 10 + Math.random() * 8;
                    pickIdleDecision(actor);
                }
            }

            while (
                actor.path.length > 1 &&
                Math.hypot(
                    actor.path[0].x - actor.pos.x,
                    actor.path[0].z - actor.pos.z,
                ) < 0.16
            ) {
                actor.path.shift();
            }

            const dest = actor.path[0] ?? actor.chatTarget ?? actor.target;
            const diff = dest.clone().sub(actor.pos);
            diff.y = 0;
            const dist = diff.length();

            if (dist > 0.06) {
                const speed = actor.isSprinting ? 6.2 : 2.7;
                const step = Math.min(dist, dt * speed);
                diff.normalize();
                actor.pos.addScaledVector(diff, step);
                actor.group.position.x = actor.pos.x;
                actor.group.position.z = actor.pos.z;
                actor.group.rotation.y = Math.atan2(diff.x, diff.z);

                const bounceFreq = actor.isSprinting ? 15.0 : 8.5;
                const bounceAmp = actor.isSprinting ? 0.11 : 0.07;
                actor.group.position.y = reduceMotion
                    ? 0
                    : Math.abs(
                          Math.sin(elapsed * bounceFreq + actor.phaseOffset),
                      ) * bounceAmp;
                actor.bodyMesh.rotation.x =
                    actor.isSprinting && !reduceMotion ? 0.16 : 0;

                // Walking / sprinting arm swing
                const swingFreq = actor.isSprinting ? 15.5 : 9.0;
                const swingAmp = actor.isSprinting ? 0.95 : 0.55;
                const swing = reduceMotion
                    ? 0
                    : Math.sin(elapsed * swingFreq + actor.phaseOffset) *
                      swingAmp;
                actor.armL.rotation.x = swing;
                actor.armR.rotation.x = -swing;
            } else {
                const justArrived = actor.path.length > 0;

                if (actor.path.length > 0) {
                    actor.path.shift();
                }

                if (justArrived) {
                    refreshNameplate(actor);
                }

                actor.isSprinting = false;
                actor.bodyMesh.rotation.x = 0;

                const faceTarget = actor.chatLookAt ?? actor.lookAt;
                const lookDiff = faceTarget.clone().sub(actor.pos);
                if (lookDiff.lengthSq() > 0.001) {
                    actor.group.rotation.y = Math.atan2(lookDiff.x, lookDiff.z);
                }

                let targetY = actor.seatLift;

                if (reduceMotion) {
                    actor.armL.rotation.x = 0;
                    actor.armR.rotation.x = 0;
                } else if (
                    actor.activity === 'nap' &&
                    actor.data.op_state === 'sleeping' &&
                    !actor.chatTarget
                ) {
                    targetY =
                        actor.seatLift +
                        Math.sin(elapsed * 1.6 + actor.phaseOffset) * 0.015;
                    actor.armL.rotation.x = 0;
                    actor.armR.rotation.x = 0;
                } else if (
                    actor.activity === 'gaming' &&
                    actor.data.op_state === 'sleeping' &&
                    !actor.chatTarget
                ) {
                    targetY =
                        actor.seatLift +
                        Math.abs(Math.sin(elapsed * 4.5 + actor.phaseOffset)) *
                            0.04;
                    actor.armL.rotation.x =
                        -0.7 + Math.sin(elapsed * 12) * 0.15;
                    actor.armR.rotation.x =
                        -0.7 + Math.cos(elapsed * 12) * 0.15;
                } else if (
                    actor.data.op_state === 'working' ||
                    actor.activity === 'desk'
                ) {
                    targetY =
                        actor.seatLift +
                        Math.sin(elapsed * 2.4 + actor.phaseOffset) * 0.02;
                    actor.armL.rotation.x =
                        -0.5 + Math.sin(elapsed * 10) * 0.08;
                    actor.armR.rotation.x =
                        -0.5 + Math.cos(elapsed * 10) * 0.08;
                } else {
                    actor.armL.rotation.x = 0;
                    actor.armR.rotation.x = 0;
                }

                actor.group.position.y +=
                    (targetY - actor.group.position.y) * Math.min(1, dt * 12);
            }

            if (actor.haloMesh) {
                actor.haloMesh.position.y = reduceMotion
                    ? 1.48
                    : 1.48 + Math.sin(elapsed * 2 + actor.phaseOffset) * 0.04;
            }

            if (actor.beaconMesh.visible) {
                actor.beaconMesh.rotation.y = reduceMotion ? 0 : elapsed * 2.2;
                actor.beaconMesh.scale.setScalar(
                    reduceMotion ? 1 : 1 + Math.sin(elapsed * 4.5) * 0.18,
                );
            }

            // Keyboard focus is drawn on the floor ring, so arrow keys show
            // sighted users which bot the announcement refers to.
            actor.ringMesh.scale.setScalar(
                actor.id === keyboardFocusId ? 1.55 : 1,
            );
        }

        for (const entry of scaleTracked) {
            entry.obj.getWorldPosition(spriteWorldPos);
            const factor = THREE.MathUtils.clamp(
                camera.position.distanceTo(spriteWorldPos) / 31,
                0.7,
                1.4,
            );
            entry.obj.scale.set(entry.baseW * factor, entry.baseH * factor, 1);
        }

        const canvasW = renderer.domElement.clientWidth;
        const canvasH = renderer.domElement.clientHeight;
        interface PlacedBubble {
            bubble: SpeechBubble;
            x: number;
            y: number;
            w: number;
            h: number;
        }
        const placed: PlacedBubble[] = [];

        for (let i = bubbles.length - 1; i >= 0; i--) {
            const b = bubbles[i];
            if (now >= b.expiresAt) {
                b.element.remove();
                bubbles.splice(i, 1);
                continue;
            }

            const actor = actors.get(b.botId);
            if (!actor) {
                b.element.style.opacity = '0';
                continue;
            }

            projVec.set(
                actor.group.position.x,
                actor.group.position.y + 2.35,
                actor.group.position.z,
            );
            projVec.project(camera);

            if (projVec.z > 1) {
                b.element.style.opacity = '0';
                continue;
            }

            const w = Math.max(b.element.offsetWidth || 200, 120);
            const h = Math.max(b.element.offsetHeight || 56, 40);
            const x = Math.max(
                w / 2 + 8,
                Math.min(
                    canvasW - w / 2 - 8,
                    (projVec.x * 0.5 + 0.5) * canvasW,
                ),
            );
            const y = Math.max(
                h + 8,
                Math.min(canvasH - 8, (-projVec.y * 0.5 + 0.5) * canvasH),
            );

            placed.push({ bubble: b, x, y, w, h });
        }

        // Resolve 2D overlap between visible speech bubbles
        placed.sort((a, b) => a.x - b.x);
        const pad = 10;
        for (let iter = 0; iter < 4; iter++) {
            for (let i = 0; i < placed.length; i++) {
                for (let j = i + 1; j < placed.length; j++) {
                    const a = placed[i];
                    const b = placed[j];
                    const overlapX =
                        (a.w + b.w) / 2 + pad - Math.abs(a.x - b.x);
                    if (overlapX <= 0) continue;

                    const aTop = a.y - a.h;
                    const bTop = b.y - b.h;
                    const overlapY =
                        Math.min(a.y, b.y) - Math.max(aTop, bTop) + pad;
                    if (overlapY <= 0) continue;

                    // Stack higher bubble upward so neither obscures the other
                    if (a.y <= b.y) {
                        a.y = Math.max(a.h + 8, a.y - overlapY);
                    } else {
                        b.y = Math.max(b.h + 8, b.y - overlapY);
                    }
                }
            }
        }

        for (const p of placed) {
            p.bubble.element.style.left = `${p.x}px`;
            p.bubble.element.style.top = `${p.y}px`;
            p.bubble.element.style.opacity = '1';
        }

        if (cameraTween) {
            const progress = Math.min(
                1,
                (now - cameraTween.startedAt) / cameraTween.duration,
            );
            const eased = 1 - Math.pow(1 - progress, 3);
            camera.position.lerpVectors(
                cameraTween.fromPos,
                cameraTween.toPos,
                eased,
            );
            controls.target.lerpVectors(
                cameraTween.fromTarget,
                cameraTween.toTarget,
                eased,
            );

            if (progress >= 1) {
                cameraTween = null;
                persistCamera();
            }
        }

        controls.update();
        renderer.render(scene, camera);
    };

    update(initialState);
    startLoop();

    const destroy = (): void => {
        destroyed = true;
        stopLoop();
        for (const tId of pendingBubbleTimeouts) {
            clearTimeout(tId);
        }
        pendingBubbleTimeouts.clear();
        resizeObserver?.disconnect();
        intersectionObserver?.disconnect();
        document.removeEventListener('visibilitychange', onVisibilityChange);
        renderer.domElement.removeEventListener('pointerdown', onPointerDown);
        renderer.domElement.removeEventListener('pointerup', onPointerUp);
        renderer.domElement.removeEventListener('pointermove', onPointerMove);
        renderer.domElement.removeEventListener('pointerleave', onPointerLeave);
        renderer.domElement.removeEventListener('keydown', onKeyDown);
        renderer.domElement.removeEventListener(
            'webglcontextlost',
            onContextLost,
        );
        persistCamera();
        controls.dispose();
        for (const b of bubbles) {
            b.element.remove();
        }
        bubbles.length = 0;
        for (const actor of actors.values()) {
            actor.own.forEach((resource) => resource.dispose());
            actor.nameMat.map?.dispose();
        }
        actors.clear();
        tooltipEl.remove();
        liveRegion.remove();
        for (const d of disposables) {
            d.dispose();
        }
        renderer.domElement.remove();
        renderer.dispose();
    };

    return { update, setCameraPreset, resize, destroy };
}

declare global {
    interface Window {
        BotOffice3D?: {
            mount: typeof mountBotOffice3D;
        };
    }
}

window.BotOffice3D = {
    mount: mountBotOffice3D,
};
